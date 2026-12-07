<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Services\Models\Provider;

/**
 * A craftsman finished a booked visit: one more job done on their profile. The caller runs it in
 * the transaction that completes the booking, which a booking leaves only once.
 */
final readonly class CountCompletedJob
{
    public function handle(Provider $provider): void
    {
        Provider::query()->whereKey($provider->id)->toBase()->increment('jobs_done');
    }
}
