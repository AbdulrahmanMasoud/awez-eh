<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Exceptions\BookingMoveNotAllowed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use Illuminate\Support\Facades\DB;

/**
 * The sales team answers or ends a viewing of a property the platform brokers, as the platform:
 * confirm, decline, cancel, complete, no-show. The resident reads "the platform" on the
 * timeline; who of the staff did it is in the timeline's actor and in the admin log, for admins
 * only. A booking with a counterpart is that counterpart's to move: never the staff's.
 */
final readonly class MoveBookingAsPlatform
{
    public const string EVENT = 'booking_moved';

    public function __construct(private MoveBooking $moveBooking) {}

    public function handle(Booking $booking, BookingMove $move, User $admin, ?string $note = null): Booking
    {
        if (! $booking->isBrokeredViewing()) {
            throw new BookingMoveNotAllowed;
        }

        return DB::transaction(function () use ($booking, $move, $admin, $note): Booking {
            $from = $booking->status;
            $moved = $this->moveBooking->handle($booking, $move, BookingActor::Platform, $admin, $note);

            AdminLog::record(self::EVENT, $moved, $admin, $note, ['status' => $from->value], ['status' => $moved->status->value]);

            return $moved;
        });
    }
}
