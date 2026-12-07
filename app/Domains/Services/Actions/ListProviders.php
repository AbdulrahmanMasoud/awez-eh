<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use App\Domains\Search\Actions\SearchForList;
use App\Domains\Search\Enums\SearchArea;
use App\Domains\Services\Data\ProviderFilters;
use App\Domains\Services\Enums\ProviderBadge;
use App\Domains\Services\Enums\ProviderSort;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\ProviderRating;
use App\Domains\Services\Support\ProviderRelations;
use App\Support\Geo\Point;
use App\Support\Search\ListSearch;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

/**
 * The public list of craftsmen: published profiles only, filtered and ordered as asked, a cursor
 * page at a time. Every order has a partial index on published rows (DECISIONS 121); "near" and
 * the distances are PostGIS's (invariant 5). With `q`, only what the search finds among the rows
 * the filters allow (through Scout, invariant 6), in any of the orders; craftsmen who match a
 * term equally well come in the list's own default order, the best rated first.
 * A signed-in caller is not shown what the accounts they blocked wrote.
 */
final readonly class ListProviders
{
    public const int PAGE_SIZE = 20;

    public function __construct(private ProviderRating $rating, private SearchForList $searchForList) {}

    /**
     * @return CursorPaginator<int, Provider>
     */
    public function handle(ProviderFilters $filters, ?User $viewer = null): CursorPaginator
    {
        $query = $this->filtered(Provider::query()->published(), $filters, $viewer);
        $hits = null;

        if ($filters->search instanceof ListSearch) {
            $hits = $this->searchForList->handle(Provider::class, SearchArea::Providers, $filters->search, fn (Builder $found): Builder => $this
                ->filtered($found, $filters, $viewer)
                ->orderByRaw(ProviderRating::SCORE_SQL.' desc', $this->rating->scoreBindings()));
            $query->foundBy($hits);
        }

        $query = match ($filters->sort) {
            ProviderSort::Relevance => Provider::query()
                ->fromSub($query->withRelevance($hits ?? throw new InvalidArgumentException('Relevance needs a search.')), 'providers')
                ->orderBy('relevance_rank'),
            ProviderSort::Rating => $this->bestRated($query),
            ProviderSort::Nearest => Provider::query()
                ->fromSub($query->withDistanceFrom($filters->near ?? throw new InvalidArgumentException('Nearest needs a location.')), 'providers')
                ->orderBy('distance_m')
                ->orderBy('id'),
            ProviderSort::JobsDone => $query->orderByDesc('jobs_done')->orderByDesc('id'),
            ProviderSort::Newest => $query->orderByDesc('id'),
        };

        return $query->with(ProviderRelations::SHOWN)->cursorPaginate(self::PAGE_SIZE);
    }

    /**
     * @param  Builder<Provider>  $query
     * @return Builder<Provider>
     */
    private function filtered(Builder $query, ProviderFilters $filters, ?User $viewer): Builder
    {
        return Blocks::hideBlockedBy($query, $viewer)
            ->when($filters->tradeIds !== [], fn (Builder $query) => $query->whereIn(
                'providers.id',
                fn (QueryBuilder $trades) => $trades->select('provider_id')->from('provider_trades')->whereIn('trade_id', $filters->tradeIds),
            ))
            ->when($filters->districtId, fn (Builder $query) => $query->where('district_id', $filters->districtId))
            ->when($filters->verified === true, fn (Builder $query) => $query->where('verification', ProviderVerification::Verified))
            ->when($filters->verified === false, fn (Builder $query) => $query->where('verification', '!=', ProviderVerification::Verified))
            ->when($filters->badge === ProviderBadge::Verified, fn (Builder $query) => $query->where('verification', ProviderVerification::Verified))
            // An earned badge: kept on the row by RefreshProviderBadges, found through the GIN index.
            ->when($filters->badge instanceof ProviderBadge && $filters->badge !== ProviderBadge::Verified, fn (Builder $query) => $query->whereJsonContains('badges', $filters->badge?->value))
            ->when($filters->near, fn (Builder $query, Point $near) => $query->reaching($near));
    }

    /**
     * Best rated first, by the Bayesian average, then the newest. The score is a column of a
     * subquery, so the cursor compares it as it compares any column; PostgreSQL flattens the
     * subquery and reads the order from the expression index.
     *
     * @param  Builder<Provider>  $query
     * @return Builder<Provider>
     */
    private function bestRated(Builder $query): Builder
    {
        $scored = $query->select('providers.*')->selectRaw(ProviderRating::SCORE_SQL.' as rating_score', $this->rating->scoreBindings());

        return Provider::query()->fromSub($scored, 'providers')->orderByDesc('rating_score')->orderByDesc('id');
    }
}
