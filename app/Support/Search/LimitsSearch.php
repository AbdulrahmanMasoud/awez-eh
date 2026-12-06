<?php

declare(strict_types=1);

namespace App\Support\Search;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A searchable model that says, as a query, which of its rows a search may return: the
 * database's form of Scout's shouldBeSearchable(). An engine with an index of its own keeps the
 * other rows out of the index; the trigram engine searches the table itself, so it asks here.
 */
interface LimitsSearch
{
    /**
     * @param  Builder<covariant Model>  $query
     */
    public function limitSearch(Builder $query): void;
}
