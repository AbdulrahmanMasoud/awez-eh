<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Enums\UserLocale;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Moderation\Exceptions\ActionNotAllowed;
use App\Domains\Moderation\Exceptions\ReasonRequired;
use App\Domains\Moderation\Support\ContentLog;
use App\Domains\Services\Actions\ApproveProvider;
use App\Domains\Services\Actions\ArchiveProvider;
use App\Domains\Services\Actions\PauseProvider;
use App\Domains\Services\Actions\RejectProvider;
use App\Domains\Services\Actions\ResumeProvider;
use App\Domains\Services\Actions\SubmitProvider;
use App\Domains\Services\Actions\TakeDownProvider;
use App\Domains\Services\Events\ProviderApproved;
use App\Domains\Services\Events\ProviderArchived;
use App\Domains\Services\Events\ProviderPaused;
use App\Domains\Services\Events\ProviderRejected;
use App\Domains\Services\Events\ProviderResumed;
use App\Domains\Services\Events\ProviderSubmitted;
use App\Domains\Services\Events\ProviderTakenDown;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Notifications\ProviderReviewed;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->owner = User::factory()->withPhone()->create();
    $this->moderator = User::factory()->admin(AdminRole::Moderator)->create();
});

it('publishes a profile waiting for review: the reviewer, the dates, and the admin log', function (): void {
    $this->travelTo(Date::parse('2026-12-04 10:00:00'));
    $provider = Provider::factory()->for($this->owner)->create(['rejection_reason' => 'سبب قديم', 'changed_since_review' => true]);

    $approved = app(ApproveProvider::class)->handle($provider, $this->moderator);

    expect($approved->status)->toBe(ContentStatus::Published)
        ->and($approved->reviewed_by)->toBe($this->moderator->id)
        ->and($approved->reviewed_at?->toDateTimeString())->toBe('2026-12-04 10:00:00')
        ->and($approved->published_at?->toDateTimeString())->toBe('2026-12-04 10:00:00')
        ->and($approved->rejection_reason)->toBeNull()
        ->and($approved->changed_since_review)->toBeFalse();

    $entry = Activity::query()->where('log_name', AdminLog::NAME)->where('event', 'approve')->sole();

    expect($entry->causer_id)->toBe($this->moderator->id)
        ->and($entry->subject_type)->toBe('provider')
        ->and($entry->attribute_changes?->toArray())->toBe(['old' => ['status' => 'pending_review'], 'attributes' => ['status' => 'published']]);
});

it('keeps the first publication date when a profile is approved again after an edit', function (): void {
    $first = Date::parse('2026-11-01 08:00:00');
    $provider = Provider::factory()->for($this->owner)->create(['published_at' => $first]);

    expect(app(ApproveProvider::class)->handle($provider, $this->moderator)->published_at?->equalTo($first))->toBeTrue();
});

it('rejects and takes down with a reason, and refuses either without one', function (): void {
    $waiting = Provider::factory()->for($this->owner)->create();
    $public = Provider::factory()->published()->create();

    expect(fn () => app(RejectProvider::class)->handle($waiting, $this->moderator, '  '))->toThrow(ReasonRequired::class)
        ->and(fn () => app(TakeDownProvider::class)->handle($public, $this->moderator, ''))->toThrow(ReasonRequired::class);

    $rejected = app(RejectProvider::class)->handle($waiting, $this->moderator, ' الصور مش واضحة. ');
    $takenDown = app(TakeDownProvider::class)->handle($public, $this->moderator, 'بلاغات كتير.');

    expect($rejected->status)->toBe(ContentStatus::Rejected)
        ->and($rejected->rejection_reason)->toBe('الصور مش واضحة.')
        ->and($takenDown->status)->toBe(ContentStatus::Rejected)
        ->and($takenDown->rejection_reason)->toBe('بلاغات كتير.')
        ->and(Activity::query()->where('event', 'take_down')->sole()->properties?->get('reason'))->toBe('بلاغات كتير.');
});

it('refuses a move the status does not allow, and says which are allowed', function (): void {
    $provider = Provider::factory()->for($this->owner)->published()->create();

    try {
        app(ApproveProvider::class)->handle($provider, $this->moderator);
        $this->fail('A published profile was approved again.');
    } catch (ActionNotAllowed $exception) {
        expect($exception->errors())->toBe(['allowed_actions' => ['take_down']]);
    }

    expect(fn () => app(SubmitProvider::class)->handle($provider, $this->owner))->toThrow(ActionNotAllowed::class)
        ->and($provider->refresh()->status)->toBe(ContentStatus::Published)
        ->and(Activity::query()->count())->toBe(0);
});

it('writes an owner\'s moves in the content log, never the admin log', function (): void {
    $provider = Provider::factory()->for($this->owner)->published()->create();

    app(PauseProvider::class)->handle($provider, $this->owner);
    app(ResumeProvider::class)->handle($provider, $this->owner);
    app(ArchiveProvider::class)->handle($provider, $this->owner);

    expect(Activity::query()->where('log_name', ContentLog::NAME)->orderBy('id')->pluck('event')->all())->toBe(['pause', 'resume', 'archive'])
        ->and(Activity::query()->where('log_name', AdminLog::NAME)->count())->toBe(0)
        ->and($provider->refresh()->status)->toBe(ContentStatus::Archived);
});

it('dispatches one event per move, after the transaction commits', function (): void {
    Event::fake([ProviderSubmitted::class, ProviderApproved::class, ProviderRejected::class, ProviderTakenDown::class, ProviderPaused::class, ProviderResumed::class, ProviderArchived::class]);
    $provider = Provider::factory()->for($this->owner)->inStatus(ContentStatus::Draft)->create();

    DB::transaction(function () use ($provider): void {
        app(SubmitProvider::class)->handle($provider, $this->owner);
        Event::assertNotDispatched(ProviderSubmitted::class);
    });

    Event::assertDispatched(ProviderSubmitted::class, fn (ProviderSubmitted $event): bool => $event->contentId === $provider->id
        && $event->from === ContentStatus::Draft
        && $event->to === ContentStatus::PendingReview);

    app(ApproveProvider::class)->handle($provider, $this->moderator);
    app(PauseProvider::class)->handle($provider, $this->owner);
    app(ResumeProvider::class)->handle($provider, $this->owner);
    app(TakeDownProvider::class)->handle($provider, $this->moderator, 'مكرر.');
    app(ArchiveProvider::class)->handle($provider, $this->owner);

    Event::assertDispatchedTimes(ProviderApproved::class, 1);
    Event::assertDispatchedTimes(ProviderPaused::class, 1);
    Event::assertDispatchedTimes(ProviderResumed::class, 1);
    Event::assertDispatched(ProviderTakenDown::class, fn (ProviderTakenDown $event): bool => $event->reason === 'مكرر.');
    Event::assertDispatchedTimes(ProviderArchived::class, 1);
    Event::assertNotDispatched(ProviderRejected::class);
});

it('tells the craftsman of each review in their own language, with the reason', function (): void {
    $english = User::factory()->withPhone()->create(['locale' => UserLocale::English]);
    $approved = Provider::factory()->for($this->owner)->create(['display_name' => 'الأسطى محمود السباك']);
    $rejected = Provider::factory()->for($english)->create(['display_name' => 'Hany the electrician']);
    $takenDown = Provider::factory()->published()->create();

    app(ApproveProvider::class)->handle($approved, $this->moderator);
    app(RejectProvider::class)->handle($rejected, $this->moderator, 'Photos are blurry.');
    app(TakeDownProvider::class)->handle($takenDown, $this->moderator, 'مكرر.');

    $notes = DatabaseNotification::query()->get();

    expect($notes)->toHaveCount(3)
        ->and($notes->pluck('type')->unique()->all())->toBe([ProviderReviewed::class])
        // jsonb keeps its own key order.
        ->and($notes->firstWhere('data.provider_id', $approved->id)?->data)->toMatchArray([
            'type' => 'provider_approve',
            'provider_id' => $approved->id,
            'title' => 'ملفك اتنشر',
            'body' => 'ملفك «الأسطى محمود السباك» بقى ظاهر للناس.',
            'reason' => null,
        ])
        ->and($notes->firstWhere('data.provider_id', $approved->id)?->notifiable_id)->toBe($this->owner->id)
        ->and($notes->firstWhere('data.provider_id', $rejected->id)?->data)->toMatchArray([
            'type' => 'provider_reject',
            'title' => 'Your profile needs changes',
            'body' => 'Your profile "Hany the electrician" was not published. See why, change it and send it again.',
            'reason' => 'Photos are blurry.',
        ])
        ->and($notes->firstWhere('data.provider_id', $rejected->id)?->notifiable_id)->toBe($english->id)
        ->and($notes->firstWhere('data.provider_id', $takenDown->id)?->data)->toMatchArray(['type' => 'provider_take_down', 'reason' => 'مكرر.']);
});

it('notifies nobody of a craftsman\'s own moves', function (): void {
    $provider = Provider::factory()->for($this->owner)->published()->create();

    app(PauseProvider::class)->handle($provider, $this->owner);
    app(ArchiveProvider::class)->handle($provider, $this->owner);

    expect(DatabaseNotification::query()->count())->toBe(0);
});
