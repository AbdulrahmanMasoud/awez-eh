<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Services\Data\ProviderFilters;
use App\Domains\Services\Enums\ProviderSort;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\ProviderRating;
use App\Domains\Services\Support\ProviderRelations;
use App\Support\Geo\Point;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

/**
 * The public list of craftsmen: published profiles only, filtered and ordered as asked, a cursor
 * page at a time. Every order has a partial index on published rows (DECISIONS 121); "near" and
 * the distances are PostGIS's (invariant 5).
 */
final readonly class ListProviders
{
    public const int PAGE_SIZE = 20;

    public function __construct(private ProviderRating $rating) {}

    /**
     * @return CursorPaginator<int, Provider>
     */
    public function handle(ProviderFilters $filters): CursorPaginator
    {
        $query = $this->filtered($filters);

        $query = match ($filters->sort) {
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
     * @return Builder<Provider>
     */
    private function filtered(ProviderFilters $filters): Builder
    {
        return Provider::query()
            ->published()
            ->when($filters->tradeIds !== [], fn (Builder $query) => $query->whereIn(
                'providers.id',
                fn (QueryBuilder $trades) => $trades->select('provider_id')->from('provider_trades')->whereIn('trade_id', $filters->tradeIds),
            ))
            ->when($filters->districtId, fn (Builder $query) => $query->where('district_id', $filters->districtId))
            ->when($filters->verified === true, fn (Builder $query) => $query->where('verification', ProviderVerification::Verified))
            ->when($filters->verified === false, fn (Builder $query) => $query->where('verification', '!=', ProviderVerification::Verified))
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
