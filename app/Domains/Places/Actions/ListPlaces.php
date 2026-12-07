<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use App\Domains\Places\Data\PlaceFilters;
use App\Domains\Places\Enums\PlaceSort;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Support\PlaceRelations;
use App\Domains\Search\Actions\SearchForList;
use App\Domains\Search\Enums\SearchArea;
use App\Support\Geo\Point;
use App\Support\Search\ListSearch;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * The public list of places: published only, filtered and ordered as asked, a cursor page at a
 * time. "Open now" and "has an offer" are answered by the database at the moment of the request
 * (DECISIONS 127), so a page is a page of open places; "near" and the distances are PostGIS's
 * (invariant 5). With `q`, only what the search finds among the rows the filters allow (through
 * Scout, invariant 6), in any of the orders.
 * A signed-in caller is not shown what the accounts they blocked wrote.
 */
final readonly class ListPlaces
{
    public const int PAGE_SIZE = 20;

    public function __construct(private SearchForList $searchForList) {}

    /**
     * @return CursorPaginator<int, Place>
     */
    public function handle(PlaceFilters $filters, CarbonImmutable $now, ?User $viewer = null): CursorPaginator
    {
        $query = $this->filtered(Place::query()->published(), $filters, $now, $viewer);
        $hits = null;

        if ($filters->search instanceof ListSearch) {
            $hits = $this->searchForList->handle(Place::class, SearchArea::Places, $filters->search, fn (Builder $found): Builder => $this->filtered($found, $filters, $now, $viewer));
            $query->foundBy($hits);
        }

        $query = match ($filters->sort) {
            PlaceSort::Relevance => Place::query()
                ->fromSub($query->withRelevance($hits ?? throw new InvalidArgumentException('Relevance needs a search.')), 'places')
                ->orderBy('relevance_rank'),
            PlaceSort::Newest => $query->orderByDesc('id'),
            PlaceSort::Name => $query->orderBy('name')->orderBy('id'),
            PlaceSort::Nearest => Place::query()
                ->fromSub($query->withDistanceFrom($filters->near ?? throw new InvalidArgumentException('Nearest needs a location.')), 'places')
                ->orderBy('distance_m')
                ->orderBy('id'),
        };

        return $query->with(PlaceRelations::listed($now))->cursorPaginate(self::PAGE_SIZE);
    }

    /**
     * @param  Builder<Place>  $query
     * @return Builder<Place>
     */
    private function filtered(Builder $query, PlaceFilters $filters, CarbonImmutable $now, ?User $viewer): Builder
    {
        return Blocks::hideBlockedBy($query, $viewer)
            ->when($filters->categoryId, fn (Builder $query, string $category) => $query->inCategory($category))
            ->when($filters->districtId, fn (Builder $query) => $query->where('district_id', $filters->districtId))
            ->when($filters->delivers !== null, fn (Builder $query) => $query->where('delivers', $filters->delivers))
            ->when($filters->openNow, fn (Builder $query) => $query->openNow($now))
            ->when($filters->hasOffers, fn (Builder $query) => $query->withOfferAt($now))
            ->when($filters->near, fn (Builder $query, Point $near) => $query->withinMeters($near, $filters->radiusMeters ?? 0));
    }
}
