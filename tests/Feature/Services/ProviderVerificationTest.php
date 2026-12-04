<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Enums\UserLocale;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Media\Models\Media;
use App\Domains\Media\Support\MediaConversions;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\Services\Actions\ApproveVerification;
use App\Domains\Services\Actions\ArchiveAccountProvider;
use App\Domains\Services\Actions\DeleteVerificationDocuments;
use App\Domains\Services\Actions\RejectVerification;
use App\Domains\Services\Actions\RequestVerification;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Events\ProviderVerificationDecided;
use App\Domains\Services\Exceptions\VerificationNotAllowed;
use App\Domains\Services\Jobs\DeleteDecidedVerificationDocuments;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Notifications\ProviderVerificationReviewed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->owner = User::factory()->withPhone()->create();
    $this->provider = Provider::factory()->for($this->owner)->published()->create();
    $this->moderator = User::factory()->admin(AdminRole::Moderator)->create();
    Sanctum::actingAs($this->owner);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function askForBadge(array $overrides = []): TestResponse
{
    return test()->post('/api/v1/me/provider/verification', [
        'id_front' => Images::upload(Images::jpegWithExif(), 'front.jpg'),
        'id_back' => Images::upload(Images::png(), 'back.png'),
        ...$overrides,
    ], ['Accept' => 'application/json']);
}

/**
 * A provider whose request was decided, with its ID images still stored.
 */
function decidedProvider(ProviderVerification $verification, string $decidedAt): Provider
{
    $provider = Provider::factory()->published()->create();

    app(RequestVerification::class)->handle($provider, $provider->user, [
        RequestVerification::FRONT => Images::file(Images::jpeg()),
        RequestVerification::BACK => Images::file(Images::jpeg()),
    ]);

    $provider->forceFill(['verification' => $verification, 'verification_decided_at' => Date::parse($decidedAt)])->save();

    return $provider;
}

it('takes the two sides of the ID and stores them privately: cleaned, with no size and no public file', function (): void {
    $this->travelTo(Date::parse('2026-12-04 09:00:00'));

    askForBadge()
        ->assertOk()
        ->assertJsonPath('data.verified', false)
        ->assertJsonPath('data.verification', ['status' => 'pending', 'rejection_reason' => null, 'requested_at' => '2026-12-04T09:00:00Z', 'decided_at' => null]);

    $documents = $this->provider->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS);

    expect($this->provider->verification)->toBe(ProviderVerification::Pending)
        ->and($this->provider->verification_requested_at?->toDateTimeString())->toBe('2026-12-04 09:00:00')
        ->and($documents)->toHaveCount(2)
        ->and($documents->map(fn ($media): mixed => $media->getCustomProperty(Media::SHOWS))->all())->toBe(['front', 'back'])
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    foreach ($documents as $media) {
        expect($media)->toBeInstanceOf(Media::class)
            ->and($media->isPrivate())->toBeTrue()
            ->and($media->disk)->toBe('local')
            ->and($media->mime_type)->toBe('image/jpeg')
            ->and($media->file_name)->toBe('photo.jpg')
            ->and($media->hasGeneratedConversion(MediaConversions::THUMB))->toBeFalse()
            ->and($media->hasGeneratedConversion(MediaConversions::LARGE))->toBeFalse();

        Storage::disk('local')->assertExists($media->getPathRelativeToRoot());
    }

    // The camera's location and model are gone from what is stored.
    $stored = (string) Storage::disk('local')->get($documents[0]->getPathRelativeToRoot());
    $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($stored), null, true) ?: [];

    expect($exif)->not->toHaveKey('GPS')
        ->and($stored)->not->toContain('Awez Test Camera');
});

it('takes a third photo of the craftsman holding the ID', function (): void {
    askForBadge(['holding_id' => Images::upload(Images::webp(), 'me.webp')])->assertOk();

    expect($this->provider->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS)->map(fn ($media): mixed => $media->getCustomProperty(Media::SHOWS))->all())
        ->toBe(['front', 'back', 'holding']);
});

it('logs the request as the craftsman\'s own, in the content log', function (): void {
    askForBadge()->assertOk();

    $entry = Activity::query()->sole();

    expect($entry->log_name)->toBe(ContentLog::NAME)
        ->and($entry->event)->toBe('verification_requested')
        ->and($entry->causer_id)->toBe($this->owner->id)
        ->and($entry->subject_id)->toBe($this->provider->id)
        ->and($entry->attribute_changes?->toArray())->toBe(['old' => ['verification' => 'unverified'], 'attributes' => ['verification' => 'pending']]);
});

it('refuses a request that is not two readable images, in Arabic', function (array $files, string $field, string $message): void {
    askForBadge($files)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonPath("errors.{$field}.0", $message);

    expect($this->provider->refresh()->verification)->toBe(ProviderVerification::Unverified)
        ->and($this->provider->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(0);
})->with([
    'no back' => [['id_back' => null], 'id_back', 'ابعت صورة ضهر البطاقة.'],
    'no front' => [['id_front' => null], 'id_front', 'ابعت صورة وش البطاقة.'],
    'text renamed to a photo' => fn (): array => [['id_front' => Images::upload('this is not an image', 'front.jpg')], 'id_front', 'الصورة لازم تكون JPEG أو PNG أو WebP.'],
    'a PDF' => fn (): array => [['id_back' => Images::upload("%PDF-1.4\n%%EOF\n", 'back.pdf')], 'id_back', 'الصورة لازم تكون JPEG أو PNG أو WebP.'],
    'a third file that is no photo' => fn (): array => [['holding_id' => Images::upload('<svg xmlns="http://www.w3.org/2000/svg"/>', 'me.svg')], 'holding_id', 'الصورة لازم تكون JPEG أو PNG أو WebP.'],
]);

it('stores all of a request\'s images or none: an unreadable one leaves no file of an ID behind', function (): void {
    // A JPEG's first bytes, then nothing an image decoder can read.
    $broken = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat('x', 200);

    askForBadge(['id_back' => Images::upload($broken, 'back.jpg')])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'unreadable_image');

    expect($this->provider->refresh()->verification)->toBe(ProviderVerification::Unverified)
        ->and($this->provider->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(0)
        ->and(Media::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(Activity::query()->count())->toBe(0);
});

it('keeps a refused request\'s images when the new request fails', function (): void {
    askForBadge()->assertOk();
    app(RejectVerification::class)->handle($this->provider, $this->moderator, 'الصورة مش واضحة.');
    $old = $this->provider->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS);

    askForBadge(['id_front' => Images::upload("\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat('x', 200), 'front.jpg')])->assertUnprocessable();

    expect($this->provider->refresh()->verification)->toBe(ProviderVerification::Rejected)
        ->and($this->provider->getMedia(Provider::VERIFICATION_DOCUMENTS)->modelKeys())->toBe($old->modelKeys());

    foreach ($old as $media) {
        Storage::disk('local')->assertExists($media->getPathRelativeToRoot());
    }
});

it('refuses a second request while one waits, and once verified', function (ProviderVerification $verification): void {
    $this->provider->forceFill(['verification' => $verification])->save();

    askForBadge()
        ->assertConflict()
        ->assertJsonPath('code', 'verification_not_allowed')
        ->assertJsonPath('errors.verification', $verification->value);

    expect($this->provider->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(0);
})->with([ProviderVerification::Pending, ProviderVerification::Verified]);

it('lets a profile ask whatever its moderation status, but not once closed', function (): void {
    $this->provider->forceFill(['status' => ContentStatus::Draft])->save();
    askForBadge()->assertOk();

    $this->provider->forceFill(['status' => ContentStatus::Archived, 'verification' => ProviderVerification::Unverified])->save();
    askForBadge()->assertConflict()->assertJsonPath('code', 'not_editable');
});

it('gives the badge on approval: who, when, the admin log, and the craftsman is told', function (): void {
    askForBadge()->assertOk();
    $this->travelTo(Date::parse('2026-12-05 12:00:00'));

    $verified = app(ApproveVerification::class)->handle($this->provider, $this->moderator);

    expect($verified->verification)->toBe(ProviderVerification::Verified)
        ->and($verified->isVerified())->toBeTrue()
        ->and($verified->verified_at?->toDateTimeString())->toBe('2026-12-05 12:00:00')
        ->and($verified->verification_decided_at?->toDateTimeString())->toBe('2026-12-05 12:00:00')
        ->and($verified->verification_decided_by)->toBe($this->moderator->id)
        ->and($verified->verificationReviewer?->is($this->moderator))->toBeTrue()
        // Moderation is another matter: the profile's status did not move.
        ->and($verified->status)->toBe(ContentStatus::Published);

    $entry = Activity::query()->where('log_name', AdminLog::NAME)->sole();

    expect($entry->event)->toBe('verification_approved')
        ->and($entry->causer_id)->toBe($this->moderator->id)
        ->and($entry->attribute_changes?->toArray())->toBe(['old' => ['verification' => 'pending'], 'attributes' => ['verification' => 'verified']]);

    $note = DatabaseNotification::query()->sole();

    expect($note->type)->toBe(ProviderVerificationReviewed::class)
        ->and($note->notifiable_id)->toBe($this->owner->id)
        ->and($note->data)->toEqual([
            'type' => 'provider_verification_verified',
            'provider_id' => $this->provider->id,
            'title' => 'ملفك اتوثّق',
            'body' => 'علامة التوثيق بقت ظاهرة على ملفك.',
            'reason' => null,
        ]);

    $this->getJson("/api/v1/providers/{$this->provider->id}")->assertJsonPath('data.verified', true);
    $this->getJson('/api/v1/me/provider')->assertJsonPath('data.verification.status', 'verified')->assertJsonPath('data.verification.decided_at', '2026-12-05T12:00:00Z');
});

it('refuses with a reason the craftsman reads in their language, and lets them ask again with new images', function (): void {
    $this->owner->forceFill(['locale' => UserLocale::English])->save();
    askForBadge()->assertOk();
    $old = $this->provider->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS);
    $oldPaths = $old->map(fn ($media): string => $media->getPathRelativeToRoot())->all();

    expect(fn () => app(RejectVerification::class)->handle($this->provider, $this->moderator, ' '))->toThrow(ReasonRequired::class);

    $rejected = app(RejectVerification::class)->handle($this->provider, $this->moderator, 'The photo of the ID is not clear.');

    expect($rejected->verification)->toBe(ProviderVerification::Rejected)
        ->and($rejected->verified_at)->toBeNull()
        ->and($rejected->verification_rejection_reason)->toBe('The photo of the ID is not clear.')
        ->and(Activity::query()->where('event', 'verification_rejected')->sole()->properties?->get('reason'))->toBe('The photo of the ID is not clear.')
        ->and(DatabaseNotification::query()->sole()->data)->toMatchArray([
            'type' => 'provider_verification_rejected',
            'title' => 'Your verification was refused',
            'reason' => 'The photo of the ID is not clear.',
        ]);

    $this->getJson('/api/v1/me/provider')
        ->assertJsonPath('data.verified', false)
        ->assertJsonPath('data.verification.status', 'rejected')
        ->assertJsonPath('data.verification.rejection_reason', 'The photo of the ID is not clear.');

    askForBadge(['holding_id' => Images::upload(Images::jpeg())])->assertOk()->assertJsonPath('data.verification', fn (array $verification): bool => $verification['status'] === 'pending'
        && $verification['rejection_reason'] === null
        && $verification['decided_at'] === null);

    $new = $this->provider->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS);

    expect($new)->toHaveCount(3)
        ->and($new->modelKeys())->not->toContain(...$old->modelKeys())
        ->and($this->provider->verification_decided_by)->toBeNull();

    foreach ($oldPaths as $path) {
        Storage::disk('local')->assertMissing($path);
    }
});

it('decides only what waits', function (ProviderVerification $verification): void {
    $this->provider->forceFill(['verification' => $verification])->save();

    expect(fn () => app(ApproveVerification::class)->handle($this->provider, $this->moderator))->toThrow(VerificationNotAllowed::class)
        ->and(fn () => app(RejectVerification::class)->handle($this->provider, $this->moderator, 'سبب.'))->toThrow(VerificationNotAllowed::class)
        ->and($this->provider->refresh()->verification)->toBe($verification)
        ->and(Activity::query()->count())->toBe(0);
})->with([ProviderVerification::Unverified, ProviderVerification::Verified, ProviderVerification::Rejected]);

it('dispatches the decision after the transaction commits', function (): void {
    $this->provider->forceFill(['verification' => ProviderVerification::Pending])->save();
    Event::fake([ProviderVerificationDecided::class]);

    DB::transaction(function (): void {
        app(ApproveVerification::class)->handle($this->provider, $this->moderator);
        Event::assertNotDispatched(ProviderVerificationDecided::class);
    });

    Event::assertDispatched(ProviderVerificationDecided::class, fn (ProviderVerificationDecided $event): bool => $event->providerId === $this->provider->id
        && $event->verification === ProviderVerification::Verified);
});

it('deletes the ID images 30 days after the decision, rows and files, and keeps the decision', function (): void {
    $this->travelTo(Date::parse('2026-12-04 12:00:00'));
    $due = decidedProvider(ProviderVerification::Verified, '2026-11-04 12:00:00');
    $refused = decidedProvider(ProviderVerification::Rejected, '2026-10-01 00:00:00');
    $recent = decidedProvider(ProviderVerification::Verified, '2026-11-04 12:00:01');
    $waiting = decidedProvider(ProviderVerification::Pending, '2026-01-01 00:00:00');
    $paths = $due->getMedia(Provider::VERIFICATION_DOCUMENTS)->map(fn ($media): string => $media->getPathRelativeToRoot())->all();
    $workPhoto = app(AddImage::class)->handle($due, Provider::WORK, Images::file(Images::jpeg()));
    Activity::query()->delete();

    expect(app(DeleteVerificationDocuments::class)->handle())->toBe(2);

    foreach ($paths as $path) {
        Storage::disk('local')->assertMissing($path);
    }

    expect($due->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(0)
        ->and($refused->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(0)
        ->and($recent->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(2)
        ->and($waiting->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(2)
        // The badge, the decision's date and the craftsman's other photos stay.
        ->and($due->verification)->toBe(ProviderVerification::Verified)
        ->and($due->verification_decided_at?->toDateTimeString())->toBe('2026-11-04 12:00:00')
        ->and(Media::query()->whereKey($workPhoto->id)->exists())->toBeTrue();

    $entries = Activity::query()->where('event', 'verification_documents_deleted')->get();

    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('subject_id')->sort()->values()->all())->toBe(collect([$due->id, $refused->id])->sort()->values()->all())
        ->and($entries->first()?->causer_id)->toBeNull()
        ->and($entries->first()?->log_name)->toBe(AdminLog::NAME);
});

it('deletes nothing twice: the job is idempotent', function (): void {
    $this->travelTo(Date::parse('2026-12-04 12:00:00'));
    decidedProvider(ProviderVerification::Verified, '2026-10-04 12:00:00');

    new DeleteDecidedVerificationDocuments()->handle(app(DeleteVerificationDocuments::class));
    new DeleteDecidedVerificationDocuments()->handle(app(DeleteVerificationDocuments::class));

    expect(app(DeleteVerificationDocuments::class)->handle())->toBe(0)
        ->and(Activity::query()->where('event', 'verification_documents_deleted')->count())->toBe(1)
        ->and(Media::query()->where('collection_name', Provider::VERIFICATION_DOCUMENTS)->count())->toBe(0);
});

it('keeps the images until the thirtieth day ends', function (): void {
    $provider = decidedProvider(ProviderVerification::Rejected, '2026-12-04 12:00:00');

    $this->travelTo(Date::parse('2027-01-03 11:59:59'));
    expect(app(DeleteVerificationDocuments::class)->handle())->toBe(0);

    $this->travelTo(Date::parse('2027-01-03 12:00:00'));
    expect(app(DeleteVerificationDocuments::class)->handle())->toBe(1)
        ->and($provider->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(0);
});

it('runs the cleanup every day, on the media queue, one at a time', function (): void {
    Queue::fake();
    $job = new DeleteDecidedVerificationDocuments;

    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->description, DeleteDecidedVerificationDocuments::class));

    expect($event?->expression)->toBe('30 3 * * *')
        ->and($job->queue)->toBe('media')
        ->and($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->backoff())->toBe([60, 300]);
});

it('deletes the ID images at once when the account is deleted, and drops a request still waiting', function (): void {
    askForBadge()->assertOk();
    $paths = $this->provider->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS)->map(fn ($media): string => $media->getPathRelativeToRoot())->all();
    $workPhoto = app(AddImage::class)->handle($this->provider, Provider::WORK, Images::file(Images::jpeg()));

    app(ArchiveAccountProvider::class)->handle($this->owner->refresh());

    foreach ($paths as $path) {
        Storage::disk('local')->assertMissing($path);
    }

    expect($this->provider->refresh()->status)->toBe(ContentStatus::Archived)
        ->and($this->provider->verification)->toBe(ProviderVerification::Unverified)
        ->and($this->provider->getMedia(Provider::VERIFICATION_DOCUMENTS))->toHaveCount(0)
        ->and(Media::query()->whereKey($workPhoto->id)->exists())->toBeTrue();

    $verified = Provider::factory()->published()->verified()->create();
    app(ArchiveAccountProvider::class)->handle($verified->user);
    app(ArchiveAccountProvider::class)->handle(User::factory()->create());

    expect($verified->refresh()->verification)->toBe(ProviderVerification::Verified)
        ->and($verified->status)->toBe(ContentStatus::Archived);
});

it('shows the images of a request in no API answer', function (): void {
    askForBadge()->assertOk();
    $ids = $this->provider->refresh()->getMedia(Provider::VERIFICATION_DOCUMENTS)->modelKeys();

    foreach (['/api/v1/me/provider', "/api/v1/providers/{$this->provider->id}", '/api/v1/providers', '/api/v1/me'] as $path) {
        $body = $this->getJson($path)->assertOk()->getContent();

        foreach ($ids as $id) {
            expect($body)->not->toContain($id);
        }

        expect($body)->not->toContain('verification_documents');
    }
});
