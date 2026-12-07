<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Bookings\Events\BookingMoved;
use App\Domains\Bookings\Events\BookingRequested;
use App\Domains\Bookings\Events\BookingRescheduled;
use App\Domains\Bookings\Listeners\TellBookingSides;
use App\Domains\Bookings\Models\Booking;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The bookings' wiring: the {booking} route binding.
 */
final class BookingsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::model('booking', Booking::class);

        // Whoever did not make a change to a booking hears of it (step 3.4).
        Event::listen(BookingRequested::class, [TellBookingSides::class, 'requested']);
        Event::listen(BookingMoved::class, [TellBookingSides::class, 'moved']);
        Event::listen(BookingRescheduled::class, [TellBookingSides::class, 'rescheduled']);
    }
}
