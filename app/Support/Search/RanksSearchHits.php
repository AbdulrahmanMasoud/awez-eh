<?php

declare(strict_types=1);

namespace App\Support\Search;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads the rows a search found (SearchHits) with the model's own query: only those rows, and
 * their place in the search's order as a column a cursor can order and compare by. The SQL
 * names `id` unqualified, as HasLocation names `location`: a join with another table fails
 * loudly as ambiguous, never silently.
 *
 * @phpstan-require-extends Model
 */
trait RanksSearchHits
{
    /**
     * Only the rows a search found.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function foundBy(Builder $query, SearchHits $hits): void
    {
        $query->whereIn($query->qualifyColumn($this->getKeyName()), $hits->keys);
    }

    /**
     * Adds `relevance_rank`, the row's place among the hits (1 is the best), beside the table's
     * own columns. Wrapped in a subquery, it is a column a cursor can order and compare by.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withRelevance(Builder $query, SearchHits $hits): void
    {
        $query
            ->select($query->qualifyColumn('*'))
            ->selectRaw('array_position(?::uuid[], id) as relevance_rank', ['{'.implode(',', $hits->keys).'}']);
    }
}
