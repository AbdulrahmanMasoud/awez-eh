<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Exceptions\BookingMoveNotAllowed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Support\PhoneNumber;

/**
 * The sales team looks at the number of the resident who asked for a brokered viewing, to
 * arrange it. The log says who looked, when and for which booking, never the number.
 */
final readonly class RevealBookingResidentPhone
{
    public const string EVENT = 'booking_resident_phone_revealed';

    public function handle(Booking $booking, User $admin): ?PhoneNumber
    {
        if (! $booking->isBrokeredViewing()) {
            throw new BookingMoveNotAllowed;
        }

        AdminLog::record(self::EVENT, $booking, $admin);

        return $booking->resident?->phone;
    }
}
