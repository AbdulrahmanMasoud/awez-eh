<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Bookings\Models\Booking;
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
    }
}
