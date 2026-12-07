<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Listeners;

use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Enums\UrgentNews;
use App\Domains\Bookings\Events\BookingMoved;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Notifications\UrgentUpdate;
use Illuminate\Support\Facades\Date;

/**
 * An urgent request that ended with nobody chosen (the resident cancelled it, or it was closed):
 * the craftsmen who offered, or could still answer, are told it is gone, and those who had not
 * answered can no longer.
 */
final class TellUrgentCraftsmen
{
    public function handle(BookingMoved $event): void
    {
        $booking = Booking::query()->find($event->bookingId);

        if (! $booking instanceof Booking || ! $booking->isUnassignedUrgent() || $booking->isSeekingCraftsman()) {
            return;
        }

        $booking->dispatches()
            ->where(fn ($open) => $open->whereNull('answer')->orWhere('answer', UrgentAnswer::Offer))
            ->with('provider.user')
            ->get()
            ->each(fn (UrgentDispatch $dispatch) => $dispatch->provider?->user?->notify(new UrgentUpdate($booking->id, UrgentNews::Withdrawn)));

        $booking->dispatches()->whereNull('answer')->update(['answer' => UrgentAnswer::Timeout, 'answered_at' => Date::now()]);
    }
}
