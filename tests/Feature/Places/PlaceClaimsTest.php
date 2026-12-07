<?php

declare(strict_types=1);

use App\Domains\Identity\Actions\DeleteAccount;
use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Media\Models\Media;
use App\Domains\Moderation\Contracts\DeletesDecidedDocuments;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Moderation\Jobs\DeleteDecidedDocuments;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\Places\Actions\ApprovePlaceClaim;
use App\Domains\Places\Actions\DeleteClaimProofs;
use App\Domains\Places\Actions\RejectPlaceClaim;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Events\PlaceClaimDecided;
use App\Domains\Places\Exceptions\ClaimAlreadyDecided;
use App\Domains\Places\Exceptions\PlaceAlreadyOwned;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\Services\Actions\DeleteVerificationDocuments;
use Carbon\CarbonImmutable;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->resident = User::factory()->withPhone()->create(['name' => 'منى السيد']);
    $this->place = Place::factory()->unclaimed()->published()->create(['name' => 'صيدلية الحياة']);
    $this->moderator = User::factory()->admin(AdminRole::Moderator)->create();
    Sanctum::actingAs($this->resident);
    $this->travelTo(CarbonImmutable::parse('2026-12-04 11:00:00', 'UTC'));
});

/**
 * @param  array<string, mixed>  $overrides
 */
function claimPlace(?Place $place = null, array $overrides = []): TestResponse
{
    $place ??= test()->place;

    return test()->post("/api/v1/places/{$place->id}/claim", [
        'note' => 'أنا صاحب الصيدلية ومعايا السجل التجاري.',
        'proof' => [Images::upload(Images::jpegWithExif()), Images::upload(Images::png(), 'register.png')],
        ...$overrides,
    ], ['Accept' => 'application/json']);
}

function claimWithProof(ClaimStatus $status, ?string $decidedAt, ?Place $place = null): PlaceClaim
{
    $factory = PlaceClaim::factory()->for($place ?? Place::factory()->unclaimed()->published()->create());
    $factory = match ($status) {
        ClaimStatus::Pending => $factory,
        ClaimStatus::Approved => $factory->approved(CarbonImmutable::parse((string) $decidedAt)),
        ClaimStatus::Rejected => $factory->rejected(CarbonImmutable::parse((string) $decidedAt)),
    };
    $claim = $factory->create();
    app(AddImage::class)->handle($claim, PlaceClaim::PROOF, Images::file(Images::jpeg()));
    app(AddImage::class)->handle($claim, PlaceClaim::PROOF, Images::file(Images::jpeg()));

    return $claim->refresh();
}

it('takes a claim of a place nobody owns, with its proof kept privately and cleaned', function (): void {
    $response = claimPlace()->assertCreated();

    $claim = PlaceClaim::query()->sole();
    $response->assertExactJson(['data' => [
        'id' => $claim->id,
        'place' => ['id' => $this->place->id, 'name' => 'صيدلية الحياة'],
        'note' => 'أنا صاحب الصيدلية ومعايا السجل التجاري.',
        'status' => 'pending',
        'rejection_reason' => null,
        'created_at' => '2026-12-04T11:00:00Z',
        'decided_at' => null,
    ]]);

    $proof = $claim->getMedia(PlaceClaim::PROOF);
    expect($claim->user_id)->toBe($this->resident->id)
        ->and($claim->status)->toBe(ClaimStatus::Pending)
        ->and($proof)->toHaveCount(2)
        // The place has no owner until a moderator decides.
        ->and($this->place->refresh()->user_id)->toBeNull();

    foreach ($proof as $media) {
        expect($media)->toBeInstanceOf(Media::class)
            ->and($media->isPrivate())->toBeTrue()
            ->and($media->disk)->toBe('local')
            ->and($media->generated_conversions)->toBe([])
            ->and($media->mime_type)->toBe('image/jpeg');
        Storage::disk('local')->assertExists($media->getPathRelativeToRoot());
        expect(exif_read_data(Storage::disk('local')->path($media->getPathRelativeToRoot())))->not->toHaveKey('GPSLatitude');
    }

    expect(Storage::disk('public')->allFiles())->toBe([]);

    $entry = Activity::query()->where('event', 'place_claim_requested')->sole();
    expect($entry->log_name)->toBe(ContentLog::NAME)->and($entry->subject_id)->toBe($this->place->id)->and($entry->causer_id)->toBe($this->resident->id);
});

it('never shows the proof in any answer', function (): void {
    claimPlace()->assertCreated();
    $claim = PlaceClaim::query()->sole();
    $ids = $claim->getMedia(PlaceClaim::PROOF)->pluck('id')->all();

    foreach ([$this->getJson('/api/v1/me/place-claims'), $this->getJson("/api/v1/places/{$this->place->id}"), $this->getJson('/api/v1/places')] as $response) {
        $response->assertOk();

        foreach ([...$ids, 'proof', 'place_claim'] as $trace) {
            expect(str_contains((string) $response->getContent(), $trace))->toBeFalse("an answer carries {$trace}");
        }
    }
});

it('refuses a claim that cannot be: an owned place, a second waiting claim, no confirmed phone', function (): void {
    claimPlace()->assertCreated();
    claimPlace()->assertConflict()->assertJsonPath('code', 'claim_exists');

    $owned = Place::factory()->published()->create();
    claimPlace($owned)->assertConflict()->assertJsonPath('code', 'place_already_owned');

    Sanctum::actingAs(User::factory()->create());
    claimPlace()->assertForbidden()->assertJsonPath('code', 'phone_required');

    expect(PlaceClaim::query()->count())->toBe(1)->and(Media::query()->count())->toBe(2);
});

it('answers 404 for a claim of a place that is not published', function (): void {
    claimPlace(Place::factory()->unclaimed()->create())->assertNotFound();
    claimPlace(Place::factory()->unclaimed()->paused()->create())->assertNotFound();

    expect(PlaceClaim::query()->count())->toBe(0);
});

it('lets another resident claim the same place, and the same resident again after a refusal', function (): void {
    claimPlace()->assertCreated();
    $first = PlaceClaim::query()->sole();

    Sanctum::actingAs(User::factory()->withPhone()->create());
    claimPlace()->assertCreated();

    app(RejectPlaceClaim::class)->handle($first, $this->moderator, 'الصورة مش واضحة.');
    Sanctum::actingAs($this->resident);
    claimPlace()->assertCreated();

    expect(PlaceClaim::query()->count())->toBe(3);
});

it('refuses an invalid claim with messages in Arabic', function (array $overrides, string $field): void {
    $response = claimPlace(null, $overrides)->assertUnprocessable()->assertJsonPath('code', 'validation_failed');

    expect($response->json('errors')[$field][0] ?? null)->toBeString()->toMatch('/\p{Arabic}/u')
        ->and(PlaceClaim::query()->count())->toBe(0);
})->with([
    'no note' => [['note' => ''], 'note'],
    'a note of a word' => [['note' => 'بتاعي'], 'note'],
    'no proof' => [['proof' => []], 'proof'],
    'four photos' => [fn (): array => ['proof' => array_map(fn (): UploadedFile => Images::upload(Images::jpeg()), range(1, 4))], 'proof'],
    'a PDF as proof' => [fn (): array => ['proof' => [File::create('register.pdf', 100)]], 'proof.0'],
]);

it('keeps no proof at all when one image cannot be read', function (): void {
    claimPlace(null, ['proof' => [Images::upload(Images::jpeg()), Images::upload(substr(Images::jpeg(), 0, 200))]])
        ->assertUnprocessable()->assertJsonPath('code', 'unreadable_image');

    expect(PlaceClaim::query()->count())->toBe(0)
        ->and(Media::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('gives the place to the claimant when a moderator approves, and tells them in their language', function (): void {
    Event::fake([PlaceClaimDecided::class]);
    claimPlace()->assertCreated();
    $claim = PlaceClaim::query()->sole();

    $decided = app(ApprovePlaceClaim::class)->handle($claim, $this->moderator);

    expect($decided->status)->toBe(ClaimStatus::Approved)
        ->and($decided->decided_by)->toBe($this->moderator->id)
        ->and($decided->decided_at?->toIso8601ZuluString())->toBe('2026-12-04T11:00:00Z')
        ->and($this->place->refresh()->user_id)->toBe($this->resident->id)
        // Its status does not move: it was published and stays so.
        ->and($this->place->status->value)->toBe('published');

    Event::assertDispatched(PlaceClaimDecided::class, fn (PlaceClaimDecided $event): bool => $event->claimId === $claim->id && $event->status === ClaimStatus::Approved);

    $entry = Activity::query()->where('event', 'place_claim_approved')->sole();
    expect($entry->log_name)->toBe(AdminLog::NAME)
        ->and($entry->subject_id)->toBe($this->place->id)
        ->and($entry->causer_id)->toBe($this->moderator->id)
        ->and(json_encode($entry->toArray()))->not->toContain($this->resident->name);

    // The owner's endpoints are theirs now.
    $this->getJson('/api/v1/me/places')->assertOk()->assertJsonPath('data.0.id', $this->place->id);
    $this->patchJson("/api/v1/places/{$this->place->id}", ['delivers' => true])->assertOk();
    $this->getJson("/api/v1/places/{$this->place->id}")->assertJsonPath('data.claimable', false);
});

it('notifies the claimant of the decision', function (ClaimStatus $status, string $title): void {
    claimPlace()->assertCreated();
    $claim = PlaceClaim::query()->sole();

    $status === ClaimStatus::Approved
        ? app(ApprovePlaceClaim::class)->handle($claim, $this->moderator)
        : app(RejectPlaceClaim::class)->handle($claim, $this->moderator, 'الصورة مش واضحة.');

    expect($this->resident->notifications()->sole()->data)->toMatchArray([
        'type' => "place_claim_{$status->value}",
        'place_claim_id' => $claim->id,
        'place_id' => $this->place->id,
        'title' => $title,
        'body' => $this->resident->notifications()->sole()->data['body'],
        'reason' => $status === ClaimStatus::Approved ? null : 'الصورة مش واضحة.',
    ])->and($this->resident->notifications()->sole()->data['body'])->toContain('صيدلية الحياة');
})->with([
    'approved' => [ClaimStatus::Approved, 'المكان بقى باسمك'],
    'rejected' => [ClaimStatus::Rejected, 'طلب الملكية اترفض'],
]);

it('writes the notification in the claimant\'s own language', function (): void {
    $this->resident->forceFill(['locale' => 'en'])->save();
    claimPlace()->assertCreated();

    app(ApprovePlaceClaim::class)->handle(PlaceClaim::query()->sole(), $this->moderator);

    expect($this->resident->notifications()->sole()->data['title'])->toBe('The place is yours');
});

it('refuses a claim with a reason, leaving the place without an owner', function (): void {
    claimPlace()->assertCreated();
    $claim = PlaceClaim::query()->sole();

    expect(fn () => app(RejectPlaceClaim::class)->handle($claim, $this->moderator, '  '))->toThrow(ReasonRequired::class);

    $decided = app(RejectPlaceClaim::class)->handle($claim, $this->moderator, ' الإثبات مش للمكان ده. ');

    expect($decided->status)->toBe(ClaimStatus::Rejected)
        ->and($decided->rejection_reason)->toBe('الإثبات مش للمكان ده.')
        ->and($this->place->refresh()->user_id)->toBeNull()
        ->and(Activity::query()->where('event', 'place_claim_rejected')->sole()->properties?->get('reason'))->toBe('الإثبات مش للمكان ده.');

    $this->getJson('/api/v1/me/place-claims')->assertOk()
        ->assertJsonPath('data.0.status', 'rejected')
        ->assertJsonPath('data.0.rejection_reason', 'الإثبات مش للمكان ده.')
        ->assertJsonPath('data.0.decided_at', '2026-12-04T11:00:00Z');
});

it('decides a claim once', function (): void {
    $claim = PlaceClaim::factory()->for($this->place)->for($this->resident)->create();
    app(ApprovePlaceClaim::class)->handle($claim, $this->moderator);

    expect(fn () => app(ApprovePlaceClaim::class)->handle($claim, $this->moderator))->toThrow(ClaimAlreadyDecided::class)
        ->and(fn () => app(RejectPlaceClaim::class)->handle($claim, $this->moderator, 'سبب'))->toThrow(ClaimAlreadyDecided::class);
});

it('refuses the other waiting claims of a place when one is approved, each told why', function (): void {
    $other = User::factory()->withPhone()->create(['locale' => 'en']);
    $winner = PlaceClaim::factory()->for($this->place)->for($this->resident)->create();
    $loser = PlaceClaim::factory()->for($this->place)->for($other)->create();
    $elsewhere = PlaceClaim::factory()->for($other)->create();

    app(ApprovePlaceClaim::class)->handle($winner, $this->moderator);

    expect($loser->refresh()->status)->toBe(ClaimStatus::Rejected)
        ->and($loser->rejection_reason)->toBe('The place was given to its owner after another claim was reviewed.')
        ->and($loser->decided_by)->toBe($this->moderator->id)
        ->and($elsewhere->refresh()->status)->toBe(ClaimStatus::Pending)
        ->and($other->notifications()->sole()->data['type'])->toBe('place_claim_rejected');
});

it('cannot approve a claim of a place that got an owner meanwhile', function (): void {
    $claim = PlaceClaim::factory()->for($this->place)->for($this->resident)->create();
    $this->place->forceFill(['user_id' => User::factory()->create()->id])->save();

    expect(fn () => app(ApprovePlaceClaim::class)->handle($claim, $this->moderator))->toThrow(PlaceAlreadyOwned::class)
        ->and($claim->refresh()->status)->toBe(ClaimStatus::Pending);
});

it('lists a resident\'s own claims only, newest first', function (): void {
    $older = PlaceClaim::factory()->for($this->resident)->create();
    $newer = PlaceClaim::factory()->for($this->resident)->rejected()->create();
    PlaceClaim::factory()->create();

    $this->getJson('/api/v1/me/place-claims')->assertOk()
        ->assertJsonPath('data.*.id', [$newer->id, $older->id])
        ->assertJsonPath('data.0.status', 'rejected')
        ->assertJsonPath('meta.per_page', 20);
});

it('deletes the proof 30 days after the decision, rows and files, keeping the decision', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00:00'));
    $due = claimWithProof(ClaimStatus::Approved, '2026-11-04 12:00:00');
    $refused = claimWithProof(ClaimStatus::Rejected, '2026-10-01 00:00:00');
    $recent = claimWithProof(ClaimStatus::Approved, '2026-11-04 12:00:01');
    $waiting = claimWithProof(ClaimStatus::Pending, null);
    $waiting->forceFill(['created_at' => '2026-01-01 00:00:00'])->save();
    $paths = $due->getMedia(PlaceClaim::PROOF)->map(fn ($media): string => $media->getPathRelativeToRoot())->all();
    Activity::query()->delete();

    expect(app(DeleteClaimProofs::class)->handle())->toBe(2);

    foreach ($paths as $path) {
        Storage::disk('local')->assertMissing($path);
    }

    expect($due->refresh()->getMedia(PlaceClaim::PROOF))->toHaveCount(0)
        ->and($refused->refresh()->getMedia(PlaceClaim::PROOF))->toHaveCount(0)
        ->and($recent->refresh()->getMedia(PlaceClaim::PROOF))->toHaveCount(2)
        ->and($waiting->refresh()->getMedia(PlaceClaim::PROOF))->toHaveCount(2)
        ->and($due->status)->toBe(ClaimStatus::Approved)
        ->and($due->decided_at?->toDateTimeString())->toBe('2026-11-04 12:00:00');

    $entries = Activity::query()->where('event', 'place_claim_proof_deleted')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('subject_id')->sort()->values()->all())->toBe(collect([$due->id, $refused->id])->sort()->values()->all())
        ->and($entries->first()?->causer_id)->toBeNull()
        ->and($entries->first()?->log_name)->toBe(AdminLog::NAME);
});

it('keeps the proof until the thirtieth day ends', function (): void {
    $claim = claimWithProof(ClaimStatus::Rejected, '2026-12-04 12:00:00');

    $this->travelTo(CarbonImmutable::parse('2027-01-03 11:59:59'));
    expect(app(DeleteClaimProofs::class)->handle())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2027-01-03 12:00:00'));
    expect(app(DeleteClaimProofs::class)->handle())->toBe(1)
        ->and($claim->refresh()->getMedia(PlaceClaim::PROOF))->toHaveCount(0);
});

it('runs one daily job for the proof of claims and the ID images of craftsmen, and deletes nothing twice', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00:00'));
    claimWithProof(ClaimStatus::Approved, '2026-10-04 12:00:00');

    $actions = collect(app()->tagged(DeletesDecidedDocuments::class))->map(fn (object $action): string => $action::class)->all();
    expect($actions)->toEqualCanonicalizing([DeleteClaimProofs::class, DeleteVerificationDocuments::class]);

    new DeleteDecidedDocuments()->handle(app());
    new DeleteDecidedDocuments()->handle(app());

    expect(Activity::query()->where('event', 'place_claim_proof_deleted')->count())->toBe(1)
        ->and(Media::query()->where('collection_name', PlaceClaim::PROOF)->count())->toBe(0);
});

it('still runs the other deletions when one of them fails', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00:00'));
    claimWithProof(ClaimStatus::Approved, '2026-10-04 12:00:00');
    app()->bind(DeleteVerificationDocuments::class, fn (): never => throw new RuntimeException('The disk is away.'));

    expect(fn () => new DeleteDecidedDocuments()->handle(app()))->toThrow(RuntimeException::class, 'The disk is away.')
        ->and(Media::query()->where('collection_name', PlaceClaim::PROOF)->count())->toBe(0);
});

it('deletes the proof at once when the account is deleted, and withdraws a claim still waiting', function (): void {
    claimPlace()->assertCreated();
    $waiting = PlaceClaim::query()->sole();
    $decided = claimWithProof(ClaimStatus::Rejected, '2026-12-01 00:00:00');
    $decided->forceFill(['user_id' => $this->resident->id])->save();
    $paths = Media::query()->where('collection_name', PlaceClaim::PROOF)->get()->map(fn (Media $media): string => $media->getPathRelativeToRoot())->all();
    expect($paths)->toHaveCount(4);

    app(DeleteAccount::class)->handle($this->resident->refresh());

    foreach ($paths as $path) {
        Storage::disk('local')->assertMissing($path);
    }

    expect(PlaceClaim::query()->whereKey($waiting->id)->exists())->toBeFalse()
        ->and($decided->refresh()->status)->toBe(ClaimStatus::Rejected)
        ->and(Media::query()->where('collection_name', PlaceClaim::PROOF)->count())->toBe(0);
});

it('leaves a deleted owner\'s place without an owner, open to a new claim', function (): void {
    $this->place->forceFill(['user_id' => $this->resident->id])->save();

    app(DeleteAccount::class)->handle($this->resident->refresh());

    expect($this->place->refresh()->user_id)->toBeNull();

    Sanctum::actingAs(User::factory()->withPhone()->create());
    claimPlace()->assertCreated();
});
