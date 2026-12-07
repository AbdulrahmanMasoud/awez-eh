<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Listeners;

use App\Domains\Bookings\Actions\DispatchUrgentBooking;
use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Services\Events\ProviderBecameUnavailable;
use Illuminate\Support\Facades\Date;

/**
 * A craftsman who stops being available while asked about urgent requests has said no to the
 * ones they had not answered: the round does not wait for them. An offer already made stands.
 */
final readonly class DeclineUrgentJobsOfUnavailable
{
    public function __construct(private DispatchUrgentBooking $dispatchUrgentBooking) {}

    public function handle(ProviderBecameUnavailable $event): void
    {
        $waiting = UrgentDispatch::query()
            ->where('provider_id', $event->providerId)
            ->whereNull('answer')
            ->whereHas('booking', fn ($booking) => $booking->seekingCraftsman());

        /** @var list<string> $bookingIds */
        $bookingIds = $waiting->clone()->pluck('booking_id')->all();

        $waiting->update(['answer' => UrgentAnswer::Decline, 'answered_at' => Date::now()]);

        foreach ($bookingIds as $bookingId) {
            $this->dispatchUrgentBooking->handle($bookingId);
        }
    }
}
