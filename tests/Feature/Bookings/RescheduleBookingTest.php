<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingEventKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Events\BookingRescheduled;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Identity\Models\User;
use App\Domains\Services\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
    $this->craftsman = Provider::factory()->published()->create();
    $this->resident = User::factory()->withPhone()->create();
    $this->visit = Booking::factory()->of($this->craftsman)->for($this->resident, 'resident')->inStatus(BookingStatus::Confirmed)->create(['scheduled_at' => '2026-12-10 13:00:00']);
    $this->new = ['scheduled_at' => '2026-12-11T17:00:00+02:00', 'reason' => '  عندي شغل في الميعاد ده.  '];
});

it('sends a confirmed booking back to be accepted when the resident moves it', function (): void {
    Event::fake([BookingRescheduled::class]);

    $this->actingAs($this->resident, 'sanctum')->postJson("/api/v1/bookings/{$this->visit->id}/reschedule", $this->new)
        ->assertOk()
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.scheduled_at', '2026-12-11T15:00:00Z')
        ->assertJsonPath('data.timeline.0', [
            'kind' => 'rescheduled', 'from_status' => 'confirmed', 'to_status' => 'requested', 'by' => 'resident', 'note' => 'عندي شغل في الميعاد ده.',
            'old_scheduled_at' => '2026-12-10T13:00:00Z', 'new_scheduled_at' => '2026-12-11T15:00:00Z', 'at' => '2026-12-08T09:00:00Z',
        ]);

    $event = BookingEvent::query()->sole();

    expect($event->kind)->toBe(BookingEventKind::Rescheduled)
        ->and($event->actor_role)->toBe(BookingActor::Resident)
        ->and($event->actor_id)->toBe($this->resident->id)
        ->and($this->visit->refresh()->status)->toBe(BookingStatus::Requested);

    Event::assertDispatched(fn (BookingRescheduled $moved): bool => $moved->bookingId === $this->visit->id && $moved->actor === BookingActor::Resident);

    // The craftsman accepts the new time, or declines it.
    $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/bookings/{$this->visit->id}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
});

it('keeps a booking confirmed when the craftsman moves it; the resident may cancel', function (): void {
    $this->actingAs($this->craftsman->user, 'sanctum')->postJson("/api/v1/bookings/{$this->visit->id}/reschedule", $this->new)
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.scheduled_at', '2026-12-11T15:00:00Z')
        ->assertJsonPath('data.timeline.0.by', 'counterpart')
        ->assertJsonPath('data.timeline.0.from_status', 'confirmed')
        ->assertJsonPath('data.timeline.0.to_status', 'confirmed');

    $this->actingAs($this->resident, 'sanctum')->getJson("/api/v1/bookings/{$this->visit->id}")->assertJsonPath('data.allowed_actions', ['cancel', 'reschedule']);
});

it('keeps a booking asked for when either side moves it before it is answered', function (string $as): void {
    $this->visit->forceFill(['status' => BookingStatus::Requested])->save();
    $user = $as === 'resident' ? $this->resident : $this->craftsman->user;

    $this->actingAs($user, 'sanctum')->postJson("/api/v1/bookings/{$this->visit->id}/reschedule", $this->new)->assertOk()->assertJsonPath('data.status', 'requested');
})->with(['resident', 'craftsman']);

it('gives no new time to a booking that started or is over', function (BookingStatus $status): void {
    $this->visit->forceFill(['status' => $status, 'completed_at' => $status === BookingStatus::Completed ? now() : null])->save();

    $this->actingAs($this->resident, 'sanctum')->postJson("/api/v1/bookings/{$this->visit->id}/reschedule", $this->new)->assertConflict()->assertJsonPath('code', 'booking_move_not_allowed');

    expect($this->visit->refresh()->scheduled_at->toIso8601ZuluString())->toBe('2026-12-10T13:00:00Z')
        ->and(BookingEvent::query()->count())->toBe(0);
})->with([BookingStatus::OnTheWay, BookingStatus::InProgress, BookingStatus::Completed, BookingStatus::Declined, BookingStatus::CancelledByResident, BookingStatus::NoShow]);

it('holds a new time to the same rules as a new booking, and wants a reason and a change', function (): void {
    $this->actingAs($this->resident, 'sanctum');

    $this->postJson("/api/v1/bookings/{$this->visit->id}/reschedule", [...$this->new, 'scheduled_at' => '2026-12-11T23:30:00+02:00'])->assertUnprocessable()->assertJsonPath('code', 'bad_booking_time')->assertJsonPath('errors.reason', 'outside_hours');
    $this->postJson("/api/v1/bookings/{$this->visit->id}/reschedule", [...$this->new, 'scheduled_at' => '2026-12-07T15:00:00+02:00'])->assertUnprocessable()->assertJsonPath('errors.reason', 'past');
    $this->postJson("/api/v1/bookings/{$this->visit->id}/reschedule", ['scheduled_at' => $this->new['scheduled_at']])->assertUnprocessable()->assertJsonStructure(['errors' => ['reason']]);
    $this->postJson("/api/v1/bookings/{$this->visit->id}/reschedule", ['scheduled_at' => $this->new['scheduled_at'], 'reason' => 'لا'])->assertUnprocessable()->assertJsonStructure(['errors' => ['reason']]);
    // The time it already has.
    $this->postJson("/api/v1/bookings/{$this->visit->id}/reschedule", [...$this->new, 'scheduled_at' => '2026-12-10T15:00:00+02:00'])->assertConflict()->assertJsonPath('code', 'booking_move_not_allowed');

    expect($this->visit->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and(BookingEvent::query()->count())->toBe(0);
});
