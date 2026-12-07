<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use App\Domains\RealEstate\Data\PropertyFilters;
use App\Domains\RealEstate\Enums\PropertySort;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Support\PropertyRelations;
use App\Domains\Search\Actions\SearchForList;
use App\Domains\Search\Enums\SearchArea;
use App\Support\Geo\Point;
use App\Support\Search\ListSearch;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * The public list: published properties only, filtered and ordered as asked, a cursor page at a
 * time. Every filter and order has a partial index on published rows (DECISIONS 107); distances
 * are computed by PostGIS (invariant 5). With `q`, only what the search finds among the rows the
 * filters allow (through Scout, invariant 6), in any of the orders.
 * A signed-in caller is not shown what the accounts they blocked wrote.
 */
final readonly class ListProperties
{
    public const int PAGE_SIZE = 20;

    public function __construct(private SearchForList $searchForList) {}

    /**
     * @return CursorPaginator<int, Property>
     */
    public function handle(PropertyFilters $filters, ?User $viewer = null): CursorPaginator
    {
        $query = $this->filtered(Property::query()->published(), $filters, $viewer);
        $hits = null;

        if ($filters->search instanceof ListSearch) {
            $hits = $this->searchForList->handle(Property::class, SearchArea::Properties, $filters->search, fn (Builder $found): Builder => $this->filtered($found, $filters, $viewer));
            $query->foundBy($hits);
        }

        $query = match ($filters->sort) {
            PropertySort::Relevance => Property::query()
                ->fromSub($query->withRelevance($hits ?? throw new InvalidArgumentException('Relevance needs a search.')), 'properties')
                ->orderBy('relevance_rank'),
            PropertySort::Newest => $query->orderByDesc('id'),
            PropertySort::PriceAsc => $this->byPrice($query)->orderBy('price_minor')->orderBy('id'),
            PropertySort::PriceDesc => $this->byPrice($query)->orderByDesc('price_minor')->orderByDesc('id'),
            PropertySort::Nearest => $this->nearest($query, $filters->near ?? throw new InvalidArgumentException('Nearest needs a location.')),
        };

        return $query->with(PropertyRelations::SHOWN)->cursorPaginate(self::PAGE_SIZE);
    }

    /**
     * @param  Builder<Property>  $query
     * @return Builder<Property>
     */
    private function filtered(Builder $query, PropertyFilters $filters, ?User $viewer): Builder
    {
        return Blocks::hideBlockedBy($query, $viewer)
            ->when($filters->purpose, fn (Builder $query) => $query->where('purpose', $filters->purpose))
            ->when($filters->types !== [], fn (Builder $query) => $query->whereIn('type', $filters->types))
            ->when($filters->districtIds !== [], fn (Builder $query) => $query->whereIn('district_id', $filters->districtIds))
            ->when($filters->priceMin, fn (Builder $query) => $query->where('price', '>=', $filters->priceMin?->getMinorAmount()->toInt()))
            ->when($filters->priceMax, fn (Builder $query) => $query->where('price', '<=', $filters->priceMax?->getMinorAmount()->toInt()))
            ->when($filters->areaMin !== null, fn (Builder $query) => $query->where('area_m2', '>=', $filters->areaMin))
            ->when($filters->areaMax !== null, fn (Builder $query) => $query->where('area_m2', '<=', $filters->areaMax))
            ->when($filters->bedroomsMin !== null, fn (Builder $query) => $query->where('bedrooms', '>=', $filters->bedroomsMin))
            ->when($filters->furnished !== null, fn (Builder $query) => $query->where('furnished', $filters->furnished))
            ->when($filters->finishing, fn (Builder $query) => $query->where('finishing', $filters->finishing))
            ->when($filters->brokered !== null, fn (Builder $query) => $query->where('brokered', $filters->brokered))
            ->when($filters->near, fn (Builder $query, Point $near) => $query->withinMeters($near, $filters->radiusMeters ?? 0));
    }

    /**
     * Ordered by distance, in whole metres, then by id. The distance is a column of a subquery, so
     * the cursor can compare it as it compares any column.
     *
     * @param  Builder<Property>  $query
     * @return Builder<Property>
     */
    private function nearest(Builder $query, Point $from): Builder
    {
        return Property::query()->fromSub($query->withDistanceFrom($from), 'properties')->orderBy('distance_m')->orderBy('id');
    }

    /**
     * The same rows with the price as a plain number of piasters (`price_minor`), which the cursor
     * can compare: the `price` attribute itself reads as Money (SortsByMoney).
     *
     * @param  Builder<Property>  $query
     * @return Builder<Property>
     */
    private function byPrice(Builder $query): Builder
    {
        return Property::query()->fromSub($query->withMinorUnits('price'), 'properties');
    }
}
