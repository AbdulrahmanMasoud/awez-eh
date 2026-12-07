<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * A craftsman is searched by the names of their trades: when an admin renames a trade, the
 * search text of its craftsmen follows. A chunk at a time; running it again changes nothing.
 */
final readonly class SyncSearchTextOfTrade
{
    private const int CHUNK = 500;

    public function handle(Trade $trade): void
    {
        Provider::query()
            ->whereHas('trades', fn (Builder $trades) => $trades->whereKey($trade->id))
            ->chunkById(self::CHUNK, function (Collection $providers): void {
                $providers->each(fn (Provider $provider): bool => $provider->syncSearchText());
            });
    }
}
