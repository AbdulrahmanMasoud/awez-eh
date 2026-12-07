<?php

declare(strict_types=1);

namespace App\Domains\Services\Listeners;

use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Events\BookingMoved;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Services\Actions\RefreshProviderBadges;
use App\Domains\Services\Models\Provider;

/**
 * A booking of a craftsman was answered (confirmed or declined, by them or by the system for
 * them): the time they take to answer changed, and with it maybe "بيرد بسرعة".
 */
final readonly class RefreshBadgesOfAnsweredBooking
{
    public function __construct(private RefreshProviderBadges $refreshProviderBadges) {}

    public function handle(BookingMoved $event): void
    {
        if ($event->from !== BookingStatus::Requested || ! in_array($event->to, [BookingStatus::Confirmed, BookingStatus::Declined], true)) {
            return;
        }

        $provider = Booking::query()->with('bookable')->find($event->bookingId)?->bookable;

        if ($provider instanceof Provider) {
            $this->refreshProviderBadges->handle($provider);
        }
    }
}
