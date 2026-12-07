<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Enums;

/**
 * What a side of a booking is told happened to it: the notification's type is `booking_<value>`.
 */
enum BookingNews: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case Declined = 'declined';
    /** The system declined it because nobody answered in time. */
    case Unanswered = 'unanswered';
    /** No craftsman took an urgent request: the resident is pointed to writing a request. */
    case UrgentUnanswered = 'urgent_unanswered';
    case OnTheWay = 'on_the_way';
    case Started = 'started';
    case Completed = 'completed';
    case CancelledByResident = 'cancelled_by_resident';
    case CancelledByCounterpart = 'cancelled_by_counterpart';
    case NoShow = 'no_show';
    case Rescheduled = 'rescheduled';

    /**
     * The news of a move to a status, by who made it. A booking never moves to `requested`
     * through a move: it starts there, or returns there with a new time.
     */
    public static function ofMove(BookingStatus $to, BookingActor $actor): ?self
    {
        return match ($to) {
            BookingStatus::Requested => null,
            BookingStatus::Confirmed => self::Confirmed,
            BookingStatus::Declined => $actor === BookingActor::System ? self::Unanswered : self::Declined,
            BookingStatus::OnTheWay => self::OnTheWay,
            BookingStatus::InProgress => self::Started,
            BookingStatus::Completed => self::Completed,
            BookingStatus::CancelledByResident => self::CancelledByResident,
            BookingStatus::CancelledByCounterpart => self::CancelledByCounterpart,
            BookingStatus::NoShow => self::NoShow,
        };
    }
}
