<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Reviews\Models\Review;
use App\Domains\Services\Actions\ApplyRatingChange;
use App\Domains\Services\Models\Provider;
use Illuminate\Support\Facades\DB;

/**
 * A moderator shows a hidden review again: it counts again, with the rating it holds now.
 * Logged with who did it. Restoring a review that is not hidden changes nothing.
 */
final readonly class RestoreReview
{
    public const string EVENT = 'review_restored';

    public function __construct(private ApplyRatingChange $applyRatingChange) {}

    public function handle(Review $review, User $moderator, ?string $reason = null): Review
    {
        return DB::transaction(function () use ($review, $moderator, $reason): Review {
            $review = Review::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();

            if (! $review->is_hidden) {
                return $review;
            }

            $review->forceFill(['is_hidden' => false, 'hidden_by' => null, 'hidden_at' => null])->save();

            $provider = $review->reviewable;

            if ($provider instanceof Provider) {
                $this->applyRatingChange->handle($provider, $review->rating, 1);
            }

            AdminLog::record(self::EVENT, $review, $moderator, $reason);

            return $review;
        });
    }
}
