<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Reviews\Models\Review;
use App\Domains\Services\Actions\ApplyRatingChange;
use App\Domains\Services\Models\Provider;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A moderator hides a review, with a reason that is logged: it leaves the craftsman's page and
 * their stars and count, in the same transaction. Its writer still reads it. Hiding a hidden
 * review changes nothing.
 */
final readonly class HideReview
{
    public const string EVENT = 'review_hidden';

    public function __construct(private ApplyRatingChange $applyRatingChange) {}

    public function handle(Review $review, User $moderator, string $reason): Review
    {
        return DB::transaction(function () use ($review, $moderator, $reason): Review {
            $review = Review::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();

            if ($review->is_hidden) {
                return $review;
            }

            $review->forceFill(['is_hidden' => true, 'hidden_by' => $moderator->id, 'hidden_at' => Date::now()])->save();

            $provider = $review->reviewable;

            if ($provider instanceof Provider) {
                $this->applyRatingChange->handle($provider, -$review->rating, -1);
            }

            AdminLog::record(self::EVENT, $review, $moderator, $reason);

            return $review;
        });
    }
}
