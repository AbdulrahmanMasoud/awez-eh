<?php

declare(strict_types=1);

use App\Domains\Bookings\Actions\MoveBooking;
use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Events\BookingMoved;
use App\Domains\Bookings\Exceptions\BookingMoveNotAllowed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
    $this->craftsman = Provider::factory()->published()->create(['jobs_done' => 4]);
    $this->resident = User::factory()->withPhone()->create();
    $this->visit = Booking::factory()->of($this->craftsman)->for($this->resident, 'resident')->create(['scheduled_at' => '2026-12-10 13:00:00']);
});

function moveAs(User $user, Booking $booking, string $move, array $body = []): TestResponse
{
    return test()->actingAs($user, 'sanctum')->postJson("/api/v1/bookings/{$booking->id}/{$move}", $body);
}

it('takes a visit from asked for to completed, step by step, and counts the job once', function (): void {
    Event::fake([BookingMoved::class]);
    $craftsman = $this->craftsman->user;

    moveAs($craftsman, $this->visit, 'confirm')->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.allowed_actions', ['cancel', 'on-the-way', 'start', 'no-show', 'reschedule']);
    moveAs($craftsman, $this->visit, 'on-the-way')->assertOk()->assertJsonPath('data.status', 'on_the_way')->assertJsonPath('data.allowed_actions', ['cancel', 'start', 'no-show']);
    moveAs($craftsman, $this->visit, 'start')->assertOk()->assertJsonPath('data.status', 'in_progress')->assertJsonPath('data.allowed_actions', ['complete']);

    expect($this->craftsman->refresh()->jobs_done)->toBe(4);

    moveAs($craftsman, $this->visit, 'complete', ['note' => '  اتغيرت الوصلة.  '])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.allowed_actions', [])
        ->assertJsonCount(4, 'data.timeline')
        ->assertJsonPath('data.timeline.3.kind', 'status')
        ->assertJsonPath('data.timeline.3.from_status', 'in_progress')
        ->assertJsonPath('data.timeline.3.to_status', 'completed')
        ->assertJsonPath('data.timeline.3.by', 'counterpart')
        ->assertJsonPath('data.timeline.3.note', 'اتغيرت الوصلة.');

    expect($this->craftsman->refresh()->jobs_done)->toBe(5)
        ->and($this->visit->refresh()->status)->toBe(BookingStatus::Completed)
        ->and(BookingEvent::query()->where('actor_id', $craftsman->id)->where('actor_role', BookingActor::Counterpart)->count())->toBe(4);

    // Said twice: refused, and not counted twice.
    moveAs($craftsman, $this->visit, 'complete')->assertConflict()->assertJsonPath('code', 'booking_move_not_allowed')->assertJsonPath('message', 'الحجز مش في حالة تسمح بكده دلوقتي.');

    expect($this->craftsman->refresh()->jobs_done)->toBe(5)
        ->and(BookingEvent::query()->count())->toBe(4);

    Event::assertDispatchedTimes(BookingMoved::class, 4);
    Event::assertDispatched(fn (BookingMoved $moved): bool => $moved->bookingId === $this->visit->id && $moved->from === BookingStatus::InProgress && $moved->to === BookingStatus::Completed && $moved->actor === BookingActor::Counterpart);
});

it('lets a craftsman next door start without being on the way', function (): void {
    moveAs($this->craftsman->user, $this->visit, 'confirm')->assertOk();
    moveAs($this->craftsman->user, $this->visit, 'start')->assertOk()->assertJsonPath('data.status', 'in_progress');
});

it('lets each side make only its own moves', function (string $as, BookingStatus $from, string $move, int $status): void {
    $this->visit->forceFill(['status' => $from])->save();
    $user = $as === 'resident' ? $this->resident : $this->craftsman->user;

    moveAs($user, $this->visit, $move)->assertStatus($status);

    if ($status === 409) {
        expect($this->visit->refresh()->status)->toBe($from)
            ->and(BookingEvent::query()->count())->toBe(0);
    }
})->with([
    'the resident does not confirm their own booking' => ['resident', BookingStatus::Requested, 'confirm', 409],
    'the resident does not decline it' => ['resident', BookingStatus::Requested, 'decline', 409],
    'the resident cancels what they asked for' => ['resident', BookingStatus::Requested, 'cancel', 200],
    'the resident cancels a confirmed booking' => ['resident', BookingStatus::Confirmed, 'cancel', 200],
    'the resident cancels while the craftsman is on the way' => ['resident', BookingStatus::OnTheWay, 'cancel', 200],
    'the resident does not cancel a visit in progress' => ['resident', BookingStatus::InProgress, 'cancel', 409],
    'the resident does not complete' => ['resident', BookingStatus::InProgress, 'complete', 409],
    'the resident does not start' => ['resident', BookingStatus::Confirmed, 'start', 409],
    'the craftsman declines' => ['craftsman', BookingStatus::Requested, 'decline', 200],
    'the craftsman does not cancel what is only asked for: they decline' => ['craftsman', BookingStatus::Requested, 'cancel', 409],
    'the craftsman cancels a confirmed booking' => ['craftsman', BookingStatus::Confirmed, 'cancel', 200],
    'the craftsman does not start what they did not confirm' => ['craftsman', BookingStatus::Requested, 'start', 409],
    'the craftsman does not complete what did not start' => ['craftsman', BookingStatus::Confirmed, 'complete', 409],
    'nothing moves a booking that is over' => ['craftsman', BookingStatus::Declined, 'confirm', 409],
    'nor a cancelled one' => ['resident', BookingStatus::CancelledByResident, 'cancel', 409],
]);

it('names a cancellation after whoever cancelled', function (): void {
    $this->visit->forceFill(['status' => BookingStatus::Confirmed])->save();
    moveAs($this->craftsman->user, $this->visit, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled_by_counterpart');

    $other = Booking::factory()->for($this->resident, 'resident')->create();
    moveAs($this->resident, $other, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled_by_resident');
});

it('marks nobody as not having come before the booking\'s time', function (): void {
    $this->visit->forceFill(['status' => BookingStatus::Confirmed])->save();

    moveAs($this->craftsman->user, $this->visit, 'no-show')->assertConflict()->assertJsonPath('code', 'booking_move_not_allowed');

    $this->travelTo(CarbonImmutable::parse('2026-12-10 13:30:00', 'UTC'));
    moveAs($this->craftsman->user, $this->visit, 'no-show')->assertOk()->assertJsonPath('data.status', 'no_show');
});

it('lets an owner confirm a viewing and say it took place, which counts no job', function (): void {
    $owner = User::factory()->withPhone()->create();
    $property = Property::factory()->for($owner)->published()->create();
    $viewing = Booking::factory()->of($property)->for($this->resident, 'resident')->create();

    moveAs($owner, $viewing, 'confirm')->assertOk()->assertJsonPath('data.allowed_actions', ['cancel', 'complete', 'no-show', 'reschedule']);
    // A viewing has no way and no start: those are a visit's.
    moveAs($owner, $viewing, 'on-the-way')->assertConflict();
    moveAs($owner, $viewing, 'start')->assertConflict();
    moveAs($owner, $viewing, 'complete')->assertOk()->assertJsonPath('data.status', 'completed');

    expect($this->craftsman->refresh()->jobs_done)->toBe(4);
});

it('knows only the seven moves', function (): void {
    moveAs($this->craftsman->user, $this->visit, 'approve')->assertNotFound();
    moveAs($this->craftsman->user, $this->visit, 'requested')->assertNotFound();
});

it('refuses a move the machine does not allow, whoever calls the Action', function (): void {
    $move = resolve(MoveBooking::class);

    expect(fn () => $move->handle($this->visit, BookingMove::Complete, BookingActor::Counterpart))->toThrow(BookingMoveNotAllowed::class)
        ->and(fn () => $move->handle($this->visit, BookingMove::Confirm, BookingActor::System))->toThrow(BookingMoveNotAllowed::class)
        ->and($move->handle($this->visit, BookingMove::Decline, BookingActor::System, $this->resident)->status)->toBe(BookingStatus::Declined);

    $event = BookingEvent::query()->sole();

    // The system has no account, whatever it was handed.
    expect($event->actor_role)->toBe(BookingActor::System)
        ->and($event->actor_id)->toBeNull();
});
