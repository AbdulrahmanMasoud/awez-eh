<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Domains\Bookings\Support\BookingWindow;
use App\Exceptions\DomainException;

/**
 * The time asked for is in the past, too far ahead, or outside the hours bookings are taken.
 */
final class BadBookingTime extends DomainException
{
    public function __construct(private readonly string $problem, private readonly BookingWindow $window)
    {
        parent::__construct('bad_booking_time', "errors.bad_booking_time.{$problem}");
    }

    public function errors(): array
    {
        return [
            'reason' => $this->problem,
            'from_hour' => $this->window->startsAtHour,
            'to_hour' => $this->window->endsAtHour,
            'ahead_days' => $this->window->aheadDays,
            'timezone' => $this->window->timezone,
        ];
    }
}
