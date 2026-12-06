<?php

declare(strict_types=1);

namespace App\Support\Casts;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ordering a cursor-paginated list by a money column. A cursor is built from the last row's
 * attributes, and a money attribute reads as a Money object (MoneyCast), which the next page's
 * query cannot compare with a bigint. So the amount is also selected under another name, as the
 * plain number of minor units; wrapped in a subquery, it is a column a cursor can order and
 * compare by, and PostgreSQL still reads the order from the column's own index.
 *
 * @phpstan-require-extends Model
 */
trait SortsByMoney
{
    /**
     * Adds `<column>_minor`, the amount in minor units, beside the columns already selected (the
     * table's own when none are).
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withMinorUnits(Builder $query, string $column): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }

        // The grammar reads "column as alias" in a select and quotes both names.
        $query->addSelect($query->qualifyColumn($column)." as {$column}_minor");
    }
}
