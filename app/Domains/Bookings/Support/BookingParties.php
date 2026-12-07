<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Support;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Models\User;

/**
 * Which side of a booking an account is on: the resident who booked, the counterpart (the owner
 * or the craftsman), or neither. The platform's staff act from the panel, never through this.
 */
final class BookingParties
{
    public static function roleOf(Booking $booking, User $user): ?BookingActor
    {
        return match ($user->id) {
            $booking->resident_id => BookingActor::Resident,
            $booking->counterpart_id => BookingActor::Counterpart,
            default => null,
        };
    }
}
