<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Services\Models\Provider;

/**
 * A craftsman's stars and number of reviews move by so much: a review written (+rating, +1),
 * edited (the difference, 0), hidden (-rating, -1) or restored. The caller runs it in the
 * transaction that changes the review, so the two never part. The badges follow.
 */
final readonly class ApplyRatingChange
{
    public function __construct(private RefreshProviderBadges $refreshProviderBadges) {}

    public function handle(Provider $provider, int $stars, int $reviews): void
    {
        if ($stars !== 0 || $reviews !== 0) {
            Provider::query()->whereKey($provider->id)->toBase()->incrementEach(['rating_sum' => $stars, 'rating_count' => $reviews]);
        }

        $this->refreshProviderBadges->handle($provider);
    }
}
