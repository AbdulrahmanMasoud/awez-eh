<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Support;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\BookingStatus;

/**
 * What an actor may do to a booking now, as the app shows it (`allowed_actions`): the moves the
 * state machine allows them, and a new time while the booking is asked for or confirmed. Pure.
 */
final readonly class BookingMoves
{
    public const string RESCHEDULE = 'reschedule';

    public function __construct(private BookingStateMachine $machine) {}

    /**
     * @return list<string>
     */
    public function allowedTo(BookingActor $actor, BookingKind $kind, BookingStatus $status): array
    {
        $allowed = [];

        foreach (BookingMove::cases() as $move) {
            if ($this->machine->canTransition($kind, $status, $move->target($actor), $actor)) {
                $allowed[] = $move->value;
            }
        }

        if ($this->mayReschedule($actor, $status)) {
            $allowed[] = self::RESCHEDULE;
        }

        return $allowed;
    }

    /** Either party, or the platform for the viewings it runs, while nothing has started. */
    public function mayReschedule(BookingActor $actor, BookingStatus $status): bool
    {
        return $actor !== BookingActor::System
            && in_array($status, [BookingStatus::Requested, BookingStatus::Confirmed], true);
    }

    /**
     * Where a new time leaves the booking: the resident moving a confirmed booking sends it back
     * to be accepted again; any other new time keeps its status.
     */
    public function statusAfterReschedule(BookingActor $actor, BookingStatus $status): BookingStatus
    {
        return $actor === BookingActor::Resident && $status === BookingStatus::Confirmed ? BookingStatus::Requested : $status;
    }
}
