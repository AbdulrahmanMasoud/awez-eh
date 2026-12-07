<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Actions;

use App\Domains\Reviews\Events\ReviewAnswered;
use App\Domains\Reviews\Exceptions\AlreadyReplied;
use App\Domains\Reviews\Models\Review;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The craftsman answers a review of theirs, once: the answer shows under it and is not edited.
 */
final readonly class ReplyToReview
{
    public function handle(Review $review, string $reply): Review
    {
        return DB::transaction(function () use ($review, $reply): Review {
            $review = Review::query()->whereKey($review->id)->lockForUpdate()->firstOrFail();

            if ($review->reply !== null) {
                throw new AlreadyReplied;
            }

            $review->forceFill(['reply' => trim($reply), 'replied_at' => Date::now()])->save();

            ReviewAnswered::dispatch($review->id);

            return $review;
        });
    }
}
