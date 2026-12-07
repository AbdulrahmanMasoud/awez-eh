<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Enums;

enum UrgentAnswer: string
{
    case Offer = 'offer';
    case Decline = 'decline';
    /** The window passed, or the request closed, before the craftsman answered. */
    case Timeout = 'timeout';

    public function label(): string
    {
        return (string) __("bookings.urgent.answers.{$this->value}");
    }
}
