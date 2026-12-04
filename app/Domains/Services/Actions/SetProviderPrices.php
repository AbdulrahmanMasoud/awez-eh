<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Services\Data\ProviderPriceLine;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\ProviderPrice;

/**
 * Makes a craftsman's price list exactly the given lines, in that order. Called by CreateProvider
 * and UpdateProvider, inside their transactions.
 */
final readonly class SetProviderPrices
{
    /**
     * @param  list<ProviderPriceLine>  $lines
     * @return bool Whether anything changed.
     */
    public function handle(Provider $provider, array $lines): bool
    {
        $current = $provider->prices()->get()
            ->map(fn (ProviderPrice $price): array => new ProviderPriceLine($price->label, $price->price_from, $price->price_to, $price->unit)->signature())
            ->all();
        $wanted = array_map(fn (ProviderPriceLine $line): array => $line->signature(), $lines);

        if ($wanted === $current) {
            return false;
        }

        $provider->prices()->delete();

        foreach ($lines as $position => $line) {
            $provider->prices()->create([
                'label' => $line->label,
                'price_from' => $line->priceFrom,
                'price_to' => $line->priceTo,
                'unit' => $line->unit,
                'sort_order' => $position + 1,
            ]);
        }

        $provider->unsetRelation('prices');

        return true;
    }
}
