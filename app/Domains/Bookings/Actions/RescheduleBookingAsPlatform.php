<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Exceptions\BookingMoveNotAllowed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The sales team gives a brokered viewing a new time, as the platform, with a reason the
 * resident reads. The booking keeps its status; the resident may cancel.
 */
final readonly class RescheduleBookingAsPlatform
{
    public const string EVENT = 'booking_rescheduled';

    public function __construct(private RescheduleBooking $rescheduleBooking) {}

    public function handle(Booking $booking, User $admin, CarbonImmutable $at, string $reason): Booking
    {
        if (! $booking->isBrokeredViewing()) {
            throw new BookingMoveNotAllowed;
        }

        return DB::transaction(function () use ($booking, $admin, $at, $reason): Booking {
            $old = $booking->scheduled_at;
            $moved = $this->rescheduleBooking->handle($booking, BookingActor::Platform, $admin, $at, $reason);

            AdminLog::record(self::EVENT, $moved, $admin, $reason, ['scheduled_at' => $old->toIso8601ZuluString()], ['scheduled_at' => $moved->scheduled_at->toIso8601ZuluString()]);

            return $moved;
        });
    }
}
