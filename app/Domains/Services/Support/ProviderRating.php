<?php

declare(strict_types=1);

namespace App\Domains\Services\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * A craftsman's rating, from the sum and the count of their reviews: never a stored float.
 *
 * What residents read is the plain average, to one decimal. What orders the public list is a
 * Bayesian average: every craftsman starts as if they had `priorCount` reviews adding up to
 * `priorStars` stars, so a newcomer with one five-star review does not pass a craftsman with
 * forty reviews averaging 4.8. Pure.
 */
final readonly class ProviderRating
{
    /**
     * The Bayesian average in SQL, written as the expression index
     * `providers_published_rating_index` holds it, with the prior's two numbers as placeholders:
     * PostgreSQL plans a query with their values in place, and orders from the index.
     */
    public const string SCORE_SQL = '((rating_sum + ?)::numeric / (rating_count + ?))';

    public function __construct(
        public int $priorCount,
        public int $priorStars,
    ) {
        if ($priorCount < 1 || $priorStars < 0) {
            throw new InvalidArgumentException('The prior is at least one review, of no fewer than zero stars.');
        }
    }

    /**
     * The plain average to one decimal ("4.6"), or null before the first review.
     */
    public static function average(int $sum, int $count): ?string
    {
        if ($count <= 0) {
            return null;
        }

        return (string) BigDecimal::of($sum)->dividedBy($count, 1, RoundingMode::HalfUp);
    }

    /**
     * The Bayesian average, as the public list orders by it.
     */
    public function score(int $sum, int $count): BigDecimal
    {
        return BigDecimal::of($sum + $this->priorStars)->dividedBy($count + $this->priorCount, 16, RoundingMode::HalfUp);
    }

    /**
     * The values of SCORE_SQL's two placeholders, in order.
     *
     * @return array{int, int}
     */
    public function scoreBindings(): array
    {
        return [$this->priorStars, $this->priorCount];
    }
}
