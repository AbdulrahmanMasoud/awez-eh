<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Events;

use App\Domains\Bookings\Enums\BookingActor;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A booking was moved to another time, by whom. Notifications listen (step 3.4).
 */
final readonly class BookingRescheduled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $bookingId, public BookingActor $actor) {}
}
