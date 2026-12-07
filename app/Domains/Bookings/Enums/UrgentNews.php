<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Enums;

/**
 * What a side of an urgent request is told.
 */
enum UrgentNews: string
{
    /** To a craftsman: an urgent job near you, answer now. Muting does not stop its push. */
    case Asked = 'asked';
    /** To the resident: a craftsman made an offer. */
    case Offered = 'offered';
    /** To the craftsman the resident chose. */
    case Accepted = 'accepted';
    /** To the other craftsmen asked: someone else was chosen. */
    case Taken = 'taken';
    /** To the craftsmen asked: the request was cancelled or closed. */
    case Withdrawn = 'withdrawn';

    /** The screen the app opens. */
    public function route(string $bookingId): string
    {
        return match ($this) {
            self::Asked => "/me/provider/urgent/{$bookingId}",
            self::Offered => "/urgent/{$bookingId}",
            self::Accepted => "/bookings/{$bookingId}",
            self::Taken, self::Withdrawn => '/me/provider/urgent',
        };
    }
}
