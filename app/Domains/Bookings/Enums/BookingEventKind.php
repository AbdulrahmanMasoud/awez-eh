<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Enums;

/**
 * What a step of a booking's timeline is: its status changed, or its time did.
 */
enum BookingEventKind: string
{
    case Status = 'status';
    case Rescheduled = 'rescheduled';

    public function label(): string
    {
        return (string) __("bookings.event_kinds.{$this->value}");
    }
}
