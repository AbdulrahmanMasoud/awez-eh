<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Exceptions\BookingMoveNotAllowed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Models\User;

/**
 * An account is being deleted: the bookings it still has open end, so nobody waits for someone
 * who is gone. As the resident it cancels; as the owner or the craftsman it declines what was
 * asked for and cancels what was confirmed. A visit already in progress is left as it is. The
 * rows stay: they are history (DECISIONS 72).
 */
final readonly class CancelAccountBookings
{
    public function __construct(private MoveBooking $moveBooking) {}

    public function handle(User $user): void
    {
        Booking::query()->open()->where('resident_id', $user->id)->get()
            ->each(fn (Booking $booking) => $this->end($booking, BookingMove::Cancel, BookingActor::Resident, $user));

        Booking::query()->open()->where('counterpart_id', $user->id)->get()
            ->each(fn (Booking $booking) => $this->end(
                $booking,
                $booking->status === BookingStatus::Requested ? BookingMove::Decline : BookingMove::Cancel,
                BookingActor::Counterpart,
                $user,
            ));
    }

    private function end(Booking $booking, BookingMove $move, BookingActor $as, User $user): void
    {
        try {
            $this->moveBooking->handle($booking, $move, $as, $user);
        } catch (BookingMoveNotAllowed) {
            // In progress: it ends by being completed, which only the craftsman on site can say.
        }
    }
}
