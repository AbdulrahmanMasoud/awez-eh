<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Reviews\Events\ReviewAnswered;
use App\Domains\Reviews\Events\ReviewWritten;
use App\Domains\Reviews\Listeners\TellOfReview;
use App\Domains\Reviews\Models\Review;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The reviews' wiring: the {review} route binding, and who hears of a review and its answer.
 */
final class ReviewsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::model('review', Review::class);

        Event::listen(ReviewWritten::class, [TellOfReview::class, 'written']);
        Event::listen(ReviewAnswered::class, [TellOfReview::class, 'answered']);
    }
}
