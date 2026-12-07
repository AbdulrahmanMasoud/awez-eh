<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Actions;

use App\Domains\Reviews\Exceptions\ReviewEditClosed;
use App\Domains\Reviews\Models\Review;
use App\Domains\Reviews\Settings\ReviewsSettings;
use App\Domains\Reviews\Support\ReviewText;
use App\Domains\Services\Actions\ApplyRatingChange;
use App\Domains\Services\Models\Provider;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The reviewer changes their rating or comment within the settings' hours of writing it. The
 * craftsman's stars follow by the difference, unless the review is hidden: a hidden review is
 * out of the counters, and comes back with whatever it says when it is restored.
 */
final readonly class EditReview
{
    public function __construct(
        private ReviewsSettings $settings,
        private ApplyRatingChange $applyRatingChange,
    ) {}

    public function handle(Review $review, int $rating, ?string $comment): Review
    {
        return DB::transaction(function () use ($review, $rating, $comment): Review {
            $review = Review::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();

            if ($review->created_at === null || Date::now()->greaterThan($review->created_at->addHours($this->settings->edit_within_hours))) {
                throw new ReviewEditClosed;
            }

            $difference = $rating - $review->rating;
            $review->fill(['rating' => $rating, 'comment' => ReviewText::clean($comment)]);

            if ($review->isDirty()) {
                $review->forceFill(['edited_at' => Date::now()])->save();
            }

            $provider = $review->reviewable;

            if (! $review->is_hidden && $provider instanceof Provider) {
                $this->applyRatingChange->handle($provider, $difference, 0);
            }

            return $review;
        });
    }
}
