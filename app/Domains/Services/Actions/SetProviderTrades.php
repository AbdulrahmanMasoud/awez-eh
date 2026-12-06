<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Services\Models\Provider;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Makes a craftsman's trades exactly the given ones, one of them primary. Called by CreateProvider
 * and UpdateProvider, inside their transactions.
 */
final readonly class SetProviderTrades
{
    /**
     * @param  list<string>  $tradeIds
     * @return bool Whether anything changed.
     */
    public function handle(Provider $provider, array $tradeIds, string $primaryTradeId): bool
    {
        $tradeIds = array_values(array_unique($tradeIds));

        if ($tradeIds === [] || count($tradeIds) > Provider::MAX_TRADES || ! in_array($primaryTradeId, $tradeIds, true)) {
            throw new InvalidArgumentException('A craftsman has 1 to '.Provider::MAX_TRADES.' trades, the primary among them.');
        }

        $wanted = [];

        foreach ($tradeIds as $id) {
            $wanted[$id] = ['is_primary' => $id === $primaryTradeId];
        }

        $current = DB::table('provider_trades')->where('provider_id', $provider->id)->pluck('is_primary', 'trade_id')
            ->map(fn (mixed $primary): array => ['is_primary' => (bool) $primary])
            ->all();

        ksort($wanted);
        ksort($current);

        if ($wanted === $current) {
            return false;
        }

        // No primary for a moment: the "one primary" index is checked row by row, and the new
        // primary may be written before the old one is cleared.
        DB::table('provider_trades')->where('provider_id', $provider->id)->update(['is_primary' => false]);
        $provider->trades()->sync($wanted);
        $provider->unsetRelation('trades');
        // A craftsman is searched by the trades' names.
        $provider->syncSearchText();

        return true;
    }
}
