<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Support\BookingMoves;
use App\Domains\Bookings\Support\BookingStateMachine;

mutates(BookingMoves::class, BookingMove::class);

beforeEach(function (): void {
    $this->moves = new BookingMoves(new BookingStateMachine);
});

it('lists what each side may do to a booking now', function (BookingActor $actor, BookingKind $kind, BookingStatus $status, array $allowed): void {
    expect($this->moves->allowedTo($actor, $kind, $status))->toBe($allowed);
})->with([
    'resident, asked for' => [BookingActor::Resident, BookingKind::ServiceVisit, BookingStatus::Requested, ['cancel', 'reschedule']],
    'craftsman, asked for' => [BookingActor::Counterpart, BookingKind::ServiceVisit, BookingStatus::Requested, ['confirm', 'decline', 'reschedule']],
    'resident, confirmed' => [BookingActor::Resident, BookingKind::ServiceVisit, BookingStatus::Confirmed, ['cancel', 'reschedule']],
    'craftsman, confirmed visit' => [BookingActor::Counterpart, BookingKind::ServiceVisit, BookingStatus::Confirmed, ['cancel', 'on-the-way', 'start', 'no-show', 'reschedule']],
    'owner, confirmed viewing' => [BookingActor::Counterpart, BookingKind::PropertyViewing, BookingStatus::Confirmed, ['cancel', 'complete', 'no-show', 'reschedule']],
    'platform, confirmed viewing' => [BookingActor::Platform, BookingKind::PropertyViewing, BookingStatus::Confirmed, ['cancel', 'complete', 'no-show', 'reschedule']],
    'platform, asked for' => [BookingActor::Platform, BookingKind::PropertyViewing, BookingStatus::Requested, ['confirm', 'decline', 'reschedule']],
    'craftsman, on the way' => [BookingActor::Counterpart, BookingKind::ServiceVisit, BookingStatus::OnTheWay, ['cancel', 'start', 'no-show']],
    'resident, on the way' => [BookingActor::Resident, BookingKind::ServiceVisit, BookingStatus::OnTheWay, ['cancel']],
    'craftsman, in progress' => [BookingActor::Counterpart, BookingKind::ServiceVisit, BookingStatus::InProgress, ['complete']],
    'resident, in progress' => [BookingActor::Resident, BookingKind::ServiceVisit, BookingStatus::InProgress, []],
    'the system, asked for' => [BookingActor::System, BookingKind::ServiceVisit, BookingStatus::Requested, ['decline']],
    'the system, confirmed' => [BookingActor::System, BookingKind::ServiceVisit, BookingStatus::Confirmed, []],
    'anyone, over' => [BookingActor::Counterpart, BookingKind::ServiceVisit, BookingStatus::Completed, []],
]);

it('lets a party give a new time only before anything has started', function (): void {
    foreach (BookingStatus::cases() as $status) {
        $open = in_array($status, [BookingStatus::Requested, BookingStatus::Confirmed], true);

        expect($this->moves->mayReschedule(BookingActor::Resident, $status))->toBe($open)
            ->and($this->moves->mayReschedule(BookingActor::Counterpart, $status))->toBe($open)
            ->and($this->moves->mayReschedule(BookingActor::Platform, $status))->toBe($open)
            ->and($this->moves->mayReschedule(BookingActor::System, $status))->toBeFalse();
    }
});

it('sends a confirmed booking back to be accepted only when the resident moves it', function (): void {
    expect($this->moves->statusAfterReschedule(BookingActor::Resident, BookingStatus::Confirmed))->toBe(BookingStatus::Requested)
        ->and($this->moves->statusAfterReschedule(BookingActor::Resident, BookingStatus::Requested))->toBe(BookingStatus::Requested)
        ->and($this->moves->statusAfterReschedule(BookingActor::Counterpart, BookingStatus::Confirmed))->toBe(BookingStatus::Confirmed)
        ->and($this->moves->statusAfterReschedule(BookingActor::Platform, BookingStatus::Confirmed))->toBe(BookingStatus::Confirmed)
        ->and($this->moves->statusAfterReschedule(BookingActor::Counterpart, BookingStatus::Requested))->toBe(BookingStatus::Requested);
});

it('leads a cancellation to the status of whoever cancels', function (): void {
    expect(BookingMove::Cancel->target(BookingActor::Resident))->toBe(BookingStatus::CancelledByResident)
        ->and(BookingMove::Cancel->target(BookingActor::Counterpart))->toBe(BookingStatus::CancelledByCounterpart)
        ->and(BookingMove::Cancel->target(BookingActor::Platform))->toBe(BookingStatus::CancelledByCounterpart)
        ->and(BookingMove::Confirm->target(BookingActor::Counterpart))->toBe(BookingStatus::Confirmed)
        ->and(BookingMove::Decline->target(BookingActor::System))->toBe(BookingStatus::Declined)
        ->and(BookingMove::OnTheWay->target(BookingActor::Counterpart))->toBe(BookingStatus::OnTheWay)
        ->and(BookingMove::Start->target(BookingActor::Counterpart))->toBe(BookingStatus::InProgress)
        ->and(BookingMove::Complete->target(BookingActor::Counterpart))->toBe(BookingStatus::Completed)
        ->and(BookingMove::NoShow->target(BookingActor::Counterpart))->toBe(BookingStatus::NoShow)
        ->and(BookingMove::values())->toBe(['confirm', 'decline', 'cancel', 'on-the-way', 'start', 'complete', 'no-show']);
});
