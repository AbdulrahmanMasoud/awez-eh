<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Marketplace\Data\UsedItemFilters;
use App\Domains\Marketplace\Enums\UsedItemSort;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Support\UsedItemRelations;
use App\Support\Geo\Point;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * The public list: published used items only, filtered and ordered as asked, a cursor page at a
 * time. Every filter and order has an index, partial on published rows; distances are computed
 * by PostGIS (invariant 5). An item without a pin is never "near" anything.
 */
final readonly class ListUsedItems
{
    public const int PAGE_SIZE = 20;

    /**
     * @return CursorPaginator<int, UsedItem>
     */
    public function handle(UsedItemFilters $filters): CursorPaginator
    {
        $query = $this->filtered($filters);

        $query = match ($filters->sort) {
            UsedItemSort::Newest => $query->orderByDesc('id'),
            UsedItemSort::PriceAsc => $this->byPrice($query)->orderBy('price_minor')->orderBy('id'),
            UsedItemSort::PriceDesc => $this->byPrice($query)->orderByDesc('price_minor')->orderByDesc('id'),
            // The distance is a column of a subquery, so the cursor compares it like any column.
            UsedItemSort::Nearest => UsedItem::query()
                ->fromSub($query->withDistanceFrom($filters->near ?? throw new InvalidArgumentException('Nearest needs a location.')), 'used_items')
                ->orderBy('distance_m')
                ->orderBy('id'),
        };

        return $query->with(UsedItemRelations::SHOWN)->cursorPaginate(self::PAGE_SIZE);
    }

    /**
     * @return Builder<UsedItem>
     */
    private function filtered(UsedItemFilters $filters): Builder
    {
        return UsedItem::query()
            ->published()
            ->when($filters->categories !== [], fn (Builder $query) => $query->whereIn('category', $filters->categories))
            ->when($filters->condition, fn (Builder $query) => $query->where('condition', $filters->condition))
            ->when($filters->priceMin, fn (Builder $query) => $query->where('price', '>=', $filters->priceMin?->getMinorAmount()->toInt()))
            ->when($filters->priceMax, fn (Builder $query) => $query->where('price', '<=', $filters->priceMax?->getMinorAmount()->toInt()))
            ->when($filters->negotiable !== null, fn (Builder $query) => $query->where('negotiable', $filters->negotiable))
            ->when($filters->districtId, fn (Builder $query) => $query->where('district_id', $filters->districtId))
            ->when($filters->near, fn (Builder $query, Point $near) => $query->withinMeters($near, $filters->radiusMeters ?? 0));
    }

    /**
     * The same rows with the price as a plain number of piasters (`price_minor`), which the cursor
     * can compare: the `price` attribute itself reads as Money (SortsByMoney).
     *
     * @param  Builder<UsedItem>  $query
     * @return Builder<UsedItem>
     */
    private function byPrice(Builder $query): Builder
    {
        return UsedItem::query()->fromSub($query->withMinorUnits('price'), 'used_items');
    }
}
