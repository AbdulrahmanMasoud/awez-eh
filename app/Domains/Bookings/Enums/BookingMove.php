<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Enums;

/**
 * What a party does to a booking, as the API names it (`POST /bookings/{id}/{move}`). The status
 * it leads to depends on who does it: a cancellation is the resident's or the counterpart's.
 */
enum BookingMove: string
{
    case Confirm = 'confirm';
    case Decline = 'decline';
    case Cancel = 'cancel';
    case OnTheWay = 'on-the-way';
    case Start = 'start';
    case Complete = 'complete';
    case NoShow = 'no-show';

    public function target(BookingActor $actor): BookingStatus
    {
        return match ($this) {
            self::Confirm => BookingStatus::Confirmed,
            self::Decline => BookingStatus::Declined,
            self::Cancel => $actor === BookingActor::Resident ? BookingStatus::CancelledByResident : BookingStatus::CancelledByCounterpart,
            self::OnTheWay => BookingStatus::OnTheWay,
            self::Start => BookingStatus::InProgress,
            self::Complete => BookingStatus::Completed,
            self::NoShow => BookingStatus::NoShow,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
