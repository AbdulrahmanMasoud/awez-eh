<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Reviews\Models\Review;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The reviews' wiring: the {review} route binding.
 */
final class ReviewsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::model('review', Review::class);
    }
}
