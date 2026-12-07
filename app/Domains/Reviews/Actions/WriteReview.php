<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Actions;

use App\Domains\Bookings\Enums\BookingKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Identity\Models\User;
use App\Domains\Reviews\Events\ReviewWritten;
use App\Domains\Reviews\Exceptions\AlreadyReviewed;
use App\Domains\Reviews\Exceptions\NotReviewable;
use App\Domains\Reviews\Exceptions\ReviewWindowClosed;
use App\Domains\Reviews\Models\Review;
use App\Domains\Reviews\Settings\ReviewsSettings;
use App\Domains\Reviews\Support\ReviewText;
use App\Domains\Services\Actions\ApplyRatingChange;
use App\Domains\Services\Models\Provider;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The resident of a completed visit rates the craftsman, once, within the settings' days of its
 * completion. Reviews exist only after a finished booking, so they cannot be written from
 * outside. The craftsman's stars and count move in the same transaction.
 *
 * Viewings are not reviewed in this version.
 */
final readonly class WriteReview
{
    public function __construct(
        private ReviewsSettings $settings,
        private ApplyRatingChange $applyRatingChange,
    ) {}

    public function handle(User $resident, Booking $booking, int $rating, ?string $comment): Review
    {
        return DB::transaction(function () use ($resident, $booking, $rating, $comment): Review {
            // The lock makes two calls for one booking wait for each other.
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $provider = $booking->bookable;

            if ($booking->resident_id !== $resident->id
                || $booking->kind !== BookingKind::ServiceVisit
                || $booking->status !== BookingStatus::Completed
                || $booking->completed_at === null
                || ! $provider instanceof Provider) {
                throw new NotReviewable;
            }

            if ($booking->review()->exists()) {
                throw new AlreadyReviewed;
            }

            if (Date::now()->greaterThan($booking->completed_at->addDays($this->settings->review_within_days))) {
                throw new ReviewWindowClosed;
            }

            $review = new Review(['rating' => $rating, 'comment' => ReviewText::clean($comment)]);
            $review->forceFill([
                'booking_id' => $booking->id,
                'reviewer_id' => $resident->id,
                'reviewable_type' => $provider->getMorphClass(),
                'reviewable_id' => $provider->id,
                'is_hidden' => false,
            ])->save();

            $this->applyRatingChange->handle($provider, $rating, 1);

            ReviewWritten::dispatch($review->id);

            return $review;
        });
    }
}
