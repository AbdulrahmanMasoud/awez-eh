<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\UrgentStep;
use App\Domains\Bookings\Models\Booking;

/**
 * Every minute, each urgent request still waiting is moved on: the round a lost job never closed,
 * and the request the resident chose nobody for. What the timed jobs already did is left as is.
 */
final readonly class SweepUrgentBookings
{
    public function __construct(private DispatchUrgentBooking $dispatchUrgentBooking) {}

    /**
     * @return int How many were given up on now.
     */
    public function handle(): int
    {
        $closed = 0;

        Booking::query()->seekingCraftsman()->select(['id'])->lazyById()->each(function (Booking $booking) use (&$closed): void {
            $closed += $this->dispatchUrgentBooking->handle($booking->id) === UrgentStep::GiveUp ? 1 : 0;
        });

        return $closed;
    }
}
