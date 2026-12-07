<?php

declare(strict_types=1);

namespace App\Domains\Services\Support;

use App\Domains\Services\Enums\ProviderBadge;

/**
 * Which badges a craftsman earned, from numbers alone. Pure: the thresholds come from the
 * settings, the numbers from RefreshProviderBadges.
 *
 * - بيرد بسرعة: the median time to answer a booking is under so many minutes, once enough
 *   bookings were answered.
 * - شغلانات كتير: so many completed jobs or more.
 * - تقييم عالي: an average of so many tenths of a star or more, over enough reviews.
 */
final readonly class BadgeRules
{
    public function __construct(
        public int $quickReplyMinutes,
        public int $quickReplyMinAnswers,
        public int $manyJobsMin,
        public int $topRatedMinTenths,
        public int $topRatedMinReviews,
    ) {}

    /**
     * @param  list<int>  $answerSeconds  How long each of the latest bookings waited for its answer.
     * @return list<ProviderBadge>
     */
    public function earned(array $answerSeconds, int $jobsDone, int $ratingSum, int $ratingCount): array
    {
        return array_values(array_filter([
            $this->repliesFast($answerSeconds) ? ProviderBadge::QuickReply : null,
            $this->hasManyJobs($jobsDone) ? ProviderBadge::ManyJobs : null,
            $this->isTopRated($ratingSum, $ratingCount) ? ProviderBadge::TopRated : null,
        ]));
    }

    /**
     * @param  list<int>  $answerSeconds
     */
    public function repliesFast(array $answerSeconds): bool
    {
        $median = self::medianDoubled($answerSeconds);

        // Twice the median, in seconds, against twice the limit, in minutes (120 half-seconds a
        // minute): the median of an even number of waits may end in a half.
        return $median !== null
            && count($answerSeconds) >= $this->quickReplyMinAnswers
            && $median < $this->quickReplyMinutes * 120;
    }

    public function hasManyJobs(int $jobsDone): bool
    {
        return $jobsDone >= $this->manyJobsMin;
    }

    public function isTopRated(int $ratingSum, int $ratingCount): bool
    {
        // sum / count >= tenths / 10, without a division.
        return $ratingCount > 0
            && $ratingCount >= $this->topRatedMinReviews
            && $ratingSum * 10 >= $this->topRatedMinTenths * $ratingCount;
    }

    /**
     * Twice the median, so it stays a whole number; null for no numbers.
     *
     * @param  list<int>  $numbers
     */
    public static function medianDoubled(array $numbers): ?int
    {
        if ($numbers === []) {
            return null;
        }

        sort($numbers);
        $count = count($numbers);
        $middle = intdiv($count, 2);

        return $count % 2 === 1
            ? $numbers[$middle] * 2
            : $numbers[$middle - 1] + $numbers[$middle];
    }
}
