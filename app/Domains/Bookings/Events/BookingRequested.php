<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A resident asked for a viewing or a visit. Notifications listen (step 3.4).
 */
final readonly class BookingRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $bookingId) {}
}
