<?php

declare(strict_types=1);

use App\Domains\Bookings\Actions\DeclineUnansweredBookings;
use App\Domains\Bookings\Actions\FlagViewingsNeedingOutcome;
use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Events\BookingMoved;
use App\Domains\Bookings\Jobs\DeclineStaleBookings;
use App\Domains\Bookings\Jobs\FlagOverdueViewings;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Bookings\Settings\BookingsSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Services\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
    $this->resident = User::factory()->withPhone()->create();
});

/** A booking asked for through the API, so its timeline starts as a real one does. */
function askedFor(User $resident, string $at): Booking
{
    $id = test()->actingAs($resident, 'sanctum')
        ->postJson('/api/v1/providers/'.Provider::factory()->published()->create()->id.'/bookings', ['scheduled_at' => $at, 'address_note' => 'فيلا 12'])
        ->assertCreated()->json('data.id');

    return Booking::query()->findOrFail($id);
}

it('declines what nobody answered for a day, once, as the system', function (): void {
    $old = askedFor($this->resident, '2026-12-20T15:00:00+02:00');
    $this->travel(20)->hours();
    $recent = askedFor($this->resident, '2026-12-20T15:00:00+02:00');
    $answered = askedFor($this->resident, '2026-12-20T15:00:00+02:00');
    $answered->forceFill(['status' => BookingStatus::Confirmed])->save();
    $this->travel(5)->hours();
    Event::fake([BookingMoved::class]);

    new DeclineStaleBookings()->handle(resolve(DeclineUnansweredBookings::class));

    expect($old->refresh()->status)->toBe(BookingStatus::Declined)
        ->and($recent->refresh()->status)->toBe(BookingStatus::Requested)
        ->and($answered->refresh()->status)->toBe(BookingStatus::Confirmed);

    $event = BookingEvent::query()->where('booking_id', $old->id)->where('to_status', BookingStatus::Declined)->sole();

    expect($event->actor_role)->toBe(BookingActor::System)
        ->and($event->actor_id)->toBeNull()
        ->and($event->from_status)->toBe(BookingStatus::Requested);

    // Invariant 7: a second run finds nothing, writes nothing, tells nobody again.
    expect(resolve(DeclineUnansweredBookings::class)->handle())->toBe(0)
        ->and(BookingEvent::query()->where('to_status', BookingStatus::Declined)->count())->toBe(1);

    Event::assertDispatchedTimes(BookingMoved::class, 1);
    Event::assertDispatched(fn (BookingMoved $moved): bool => $moved->bookingId === $old->id && $moved->actor === BookingActor::System && $moved->to === BookingStatus::Declined);
});

it('declines what is still unanswered two hours before its time', function (): void {
    // 13:00, 11:01 and 11:00 UTC today: the clock is at 9:00.
    $far = askedFor($this->resident, '2026-12-08T15:00:00+02:00');
    $justOutside = askedFor($this->resident, '2026-12-08T13:01:00+02:00');
    $due = askedFor($this->resident, '2026-12-08T13:00:00+02:00');

    expect(resolve(DeclineUnansweredBookings::class)->handle())->toBe(1)
        ->and($due->refresh()->status)->toBe(BookingStatus::Declined)
        ->and($justOutside->refresh()->status)->toBe(BookingStatus::Requested)
        ->and($far->refresh()->status)->toBe(BookingStatus::Requested);
});

it('follows the waits an admin sets', function (): void {
    BookingsSettings::fake(['decline_unanswered_after_hours' => 2, 'decline_unanswered_before_minutes' => 30]);
    $booking = askedFor($this->resident, '2026-12-08T13:00:00+02:00');

    // Two hours before its time is no longer too close, and it has waited no two hours yet.
    expect(resolve(DeclineUnansweredBookings::class)->handle())->toBe(0);

    $this->travel(1)->hours();
    expect(resolve(DeclineUnansweredBookings::class)->handle())->toBe(0);

    $this->travel(31)->minutes();
    expect(resolve(DeclineUnansweredBookings::class)->handle())->toBe(1)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Declined);
});

it('starts the wait again when a confirmed booking is sent back to be accepted', function (): void {
    $booking = askedFor($this->resident, '2026-12-20T15:00:00+02:00');
    $craftsman = User::query()->findOrFail($booking->counterpart_id);
    $this->actingAs($craftsman, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/confirm")->assertOk();

    $this->travel(30)->hours();
    $this->actingAs($this->resident, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/reschedule", ['scheduled_at' => '2026-12-21T15:00:00+02:00', 'reason' => 'مسافر يومها'])->assertOk()->assertJsonPath('data.status', 'requested');

    // Asked for 30 hours ago, but waiting for an answer only since now.
    expect(resolve(DeclineUnansweredBookings::class)->handle())->toBe(0);

    $this->travel(24)->hours();
    expect(resolve(DeclineUnansweredBookings::class)->handle())->toBe(1)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Declined);
});

it('marks a confirmed viewing a day past its time as waiting for its outcome, and completes nothing', function (): void {
    $due = Booking::factory()->propertyViewing()->inStatus(BookingStatus::Confirmed)->create(['scheduled_at' => '2026-12-07 09:00:00']);
    $yesterdayEvening = Booking::factory()->propertyViewing()->inStatus(BookingStatus::Confirmed)->create(['scheduled_at' => '2026-12-07 15:00:00']);
    $unanswered = Booking::factory()->propertyViewing()->create(['scheduled_at' => '2026-12-06 09:00:00']);
    $visit = Booking::factory()->inStatus(BookingStatus::Confirmed)->create(['scheduled_at' => '2026-12-06 09:00:00']);

    new FlagOverdueViewings()->handle(resolve(FlagViewingsNeedingOutcome::class));

    expect($due->refresh()->outcome_due_at?->toIso8601ZuluString())->toBe('2026-12-08T09:00:00Z')
        // Nothing is decided for anyone: it is still confirmed.
        ->and($due->status)->toBe(BookingStatus::Confirmed)
        ->and($yesterdayEvening->refresh()->outcome_due_at)->toBeNull()
        ->and($unanswered->refresh()->outcome_due_at)->toBeNull()
        ->and($visit->refresh()->outcome_due_at)->toBeNull()
        ->and(BookingEvent::query()->count())->toBe(0);

    $this->travel(3)->hours();

    // Run again: the mark keeps the time it was first made.
    expect(resolve(FlagViewingsNeedingOutcome::class)->handle())->toBe(0)
        ->and($due->refresh()->outcome_due_at?->toIso8601ZuluString())->toBe('2026-12-08T09:00:00Z');

    // Saying what happened clears it.
    $owner = User::query()->findOrFail($due->counterpart_id);
    $this->actingAs($owner, 'sanctum')->postJson("/api/v1/bookings/{$due->id}/complete")->assertOk();

    expect($due->refresh()->outcome_due_at)->toBeNull();
});

it('runs both on the scheduler', function (): void {
    $events = collect(resolve(Schedule::class)->events());

    expect($events->first(fn ($event): bool => str_contains((string) $event->description, 'DeclineStaleBookings'))?->expression)->toBe('*/15 * * * *')
        ->and($events->first(fn ($event): bool => str_contains((string) $event->description, 'FlagOverdueViewings'))?->expression)->toBe('0 * * * *');
});

it('ends an account\'s open bookings when the account is deleted, and keeps the rows', function (): void {
    $mine = Booking::factory()->for($this->resident, 'resident')->inStatus(BookingStatus::Confirmed)->create();
    $done = Booking::factory()->for($this->resident, 'resident')->inStatus(BookingStatus::Completed)->create();
    $profile = Provider::factory()->for($this->resident)->published()->create();
    $asked = Booking::factory()->of($profile)->create();
    $confirmed = Booking::factory()->of($profile)->inStatus(BookingStatus::Confirmed)->create();
    $underWay = Booking::factory()->of($profile)->inStatus(BookingStatus::InProgress)->create();

    $this->actingAs($this->resident, 'sanctum')->deleteJson('/api/v1/me')->assertSuccessful();

    expect($mine->refresh()->status)->toBe(BookingStatus::CancelledByResident)
        ->and($done->refresh()->status)->toBe(BookingStatus::Completed)
        ->and($asked->refresh()->status)->toBe(BookingStatus::Declined)
        ->and($confirmed->refresh()->status)->toBe(BookingStatus::CancelledByCounterpart)
        // Only the craftsman on site ends a visit under way.
        ->and($underWay->refresh()->status)->toBe(BookingStatus::InProgress)
        ->and(BookingEvent::query()->where('actor_id', $this->resident->id)->count())->toBe(3);
});
