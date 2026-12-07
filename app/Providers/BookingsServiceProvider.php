<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Bookings\Events\BookingMoved;
use App\Domains\Bookings\Events\BookingRequested;
use App\Domains\Bookings\Events\BookingRescheduled;
use App\Domains\Bookings\Listeners\DeclineUrgentJobsOfUnavailable;
use App\Domains\Bookings\Listeners\TellBookingSides;
use App\Domains\Bookings\Listeners\TellUrgentCraftsmen;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Bookings\Support\UrgentRounds;
use App\Domains\Services\Events\ProviderBecameUnavailable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The bookings' wiring: the {booking} route binding.
 */
final class BookingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The timing of urgent requests, from the settings as they stand.
        $this->app->bind(function (): UrgentRounds {
            $settings = resolve(UrgentSettings::class);

            return new UrgentRounds($settings->offer_window_seconds, $settings->max_rounds, $settings->expire_minutes);
        });
    }

    public function boot(): void
    {
        Route::model('booking', Booking::class);

        // Whoever did not make a change to a booking hears of it (step 3.4).
        Event::listen(BookingRequested::class, [TellBookingSides::class, 'requested']);
        Event::listen(BookingMoved::class, [TellBookingSides::class, 'moved']);
        Event::listen(BookingRescheduled::class, [TellBookingSides::class, 'rescheduled']);

        // "A craftsman in 30 minutes" (step 3.3): the craftsmen asked hear when a request ends
        // with nobody chosen, and one who stops being available has said no.
        Event::listen(BookingMoved::class, TellUrgentCraftsmen::class);
        Event::listen(ProviderBecameUnavailable::class, DeclineUrgentJobsOfUnavailable::class);
    }
}
