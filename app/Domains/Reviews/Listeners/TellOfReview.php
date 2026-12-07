<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Listeners;

use App\Domains\Reviews\Events\ReviewAnswered;
use App\Domains\Reviews\Events\ReviewWritten;
use App\Domains\Reviews\Models\Review;
use App\Domains\Reviews\Notifications\ReviewReceived;
use App\Domains\Reviews\Notifications\ReviewReplyReceived;
use App\Domains\Services\Models\Provider;

/**
 * The craftsman hears of a review of their work, and its writer hears of the answer.
 */
final class TellOfReview
{
    public function written(ReviewWritten $event): void
    {
        $review = Review::query()->with('reviewable')->find($event->reviewId);
        $provider = $review?->reviewable;

        if ($review instanceof Review && $provider instanceof Provider) {
            $provider->user?->notify(new ReviewReceived($review->id, $provider->id, $review->rating));
        }
    }

    public function answered(ReviewAnswered $event): void
    {
        $review = Review::query()->with(['reviewable', 'reviewer'])->find($event->reviewId);
        $provider = $review?->reviewable;

        if ($review instanceof Review && $provider instanceof Provider) {
            $review->reviewer?->notify(new ReviewReplyReceived($review->id, $review->booking_id, $provider->display_name));
        }
    }
}
