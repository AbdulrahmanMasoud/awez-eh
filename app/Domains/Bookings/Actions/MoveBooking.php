<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Events\BookingMoved;
use App\Domains\Bookings\Exceptions\BookingMoveNotAllowed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Support\BookingStateMachine;
use App\Domains\Identity\Models\User;
use App\Domains\Services\Actions\CountCompletedJob;
use App\Domains\Services\Models\Provider;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Every change of a booking's status: confirm, decline, cancel, on the way, start, complete,
 * no-show. The row is locked, BookingStateMachine says whether this actor may make this move
 * from where the booking is now, the step joins the timeline, and BookingMoved is dispatched
 * after commit. Two calls at once: the second finds the new status and is refused.
 *
 * - Nobody is marked as not having shown up before the booking's time.
 * - A completed visit adds one to the craftsman's jobs done, in the same transaction.
 */
final readonly class MoveBooking
{
    public function __construct(
        private BookingStateMachine $machine,
        private RecordBookingEvent $recordBookingEvent,
        private CountCompletedJob $countCompletedJob,
    ) {}

    public function handle(Booking $booking, BookingMove $move, BookingActor $actor, ?User $by = null, ?string $note = null): Booking
    {
        return DB::transaction(function () use ($booking, $move, $actor, $by, $note): Booking {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $from = $booking->status;
            $to = $move->target($actor);

            if (! $this->machine->canTransition($booking->kind, $from, $to, $actor)) {
                throw new BookingMoveNotAllowed;
            }

            if ($to === BookingStatus::NoShow && $booking->scheduled_at->isFuture()) {
                throw new BookingMoveNotAllowed;
            }

            // Whatever was waiting for an outcome has one now.
            $booking->forceFill([
                'status' => $to,
                'outcome_due_at' => null,
                // Opens the days a review may be written in (step 3.2).
                'completed_at' => $to === BookingStatus::Completed ? Date::now() : null,
            ])->save();
            $this->recordBookingEvent->status($booking, $from, $to, $actor, $by, $note === null || trim($note) === '' ? null : trim($note));

            if ($to === BookingStatus::Completed && $booking->kind === BookingKind::ServiceVisit) {
                $provider = $booking->bookable;

                if ($provider instanceof Provider) {
                    $this->countCompletedJob->handle($provider);
                }
            }

            BookingMoved::dispatch($booking->id, $from, $to, $actor);

            return $booking;
        });
    }
}
