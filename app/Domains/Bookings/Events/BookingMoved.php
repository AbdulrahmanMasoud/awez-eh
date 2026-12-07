<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Events;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A booking changed status: who moved it, from what, to what. Notifications listen (step 3.4).
 */
final readonly class BookingMoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $bookingId,
        public BookingStatus $from,
        public BookingStatus $to,
        public BookingActor $actor,
    ) {}
}
