<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Settings;

use App\Domains\Services\Support\BadgeRules;
use Spatie\LaravelSettings\Settings;

/**
 * What an admin tunes for reviews and badges (إعدادات التقييمات): how long after a visit a review
 * may be written and edited, and what earns each badge. Defaults are in database/settings.
 */
final class ReviewsSettings extends Settings
{
    /** A completed visit may be reviewed for this many days. */
    public int $review_within_days;

    /** A review may be edited by its writer for this many hours. */
    public int $edit_within_hours;

    /** "بيرد بسرعة": the median time to answer a booking is under this many minutes. */
    public int $quick_reply_minutes;

    /** Over this many of the craftsman's latest answered bookings. */
    public int $quick_reply_sample;

    /** And only once this many bookings were answered. */
    public int $quick_reply_min_answers;

    /** "شغلانات كتير": this many completed jobs or more. */
    public int $many_jobs_min;

    /** "تقييم عالي": an average of this many tenths of a star or more (45 is 4.5). */
    public int $top_rated_min_tenths;

    /** Over this many reviews or more. */
    public int $top_rated_min_reviews;

    public static function group(): string
    {
        return 'reviews';
    }

    public function badgeRules(): BadgeRules
    {
        return new BadgeRules(
            $this->quick_reply_minutes,
            $this->quick_reply_min_answers,
            $this->many_jobs_min,
            $this->top_rated_min_tenths,
            $this->top_rated_min_reviews,
        );
    }

    /**
     * @return array<string, int>
     */
    public function values(): array
    {
        return [
            'review_within_days' => $this->review_within_days,
            'edit_within_hours' => $this->edit_within_hours,
            'quick_reply_minutes' => $this->quick_reply_minutes,
            'quick_reply_sample' => $this->quick_reply_sample,
            'quick_reply_min_answers' => $this->quick_reply_min_answers,
            'many_jobs_min' => $this->many_jobs_min,
            'top_rated_min_tenths' => $this->top_rated_min_tenths,
            'top_rated_min_reviews' => $this->top_rated_min_reviews,
        ];
    }
}
