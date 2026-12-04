<?php

declare(strict_types=1);

namespace App\Support\Geo;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Near me" for a model with a geography(Point, 4326) `location` column. Both scopes run in
 * PostgreSQL, on the ellipsoid, where the column's GiST index serves ST_DWithin (invariant 5).
 *
 * The SQL is literal and names `location` unqualified: a join with another table that has a
 * `location` column fails loudly as ambiguous, never silently.
 */
trait HasLocation
{
    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withinMeters(Builder $query, Point $from, int $meters): void
    {
        // Longitude first: PostGIS points are (x, y).
        $query->whereRaw(
            'ST_DWithin(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
            [$from->longitude, $from->latitude, $meters],
        );
    }

    /**
     * Adds `distance_m`, the distance from the point in whole metres, beside the table's own
     * columns. Wrapped in a subquery, it is a column a cursor can order and compare by.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withDistanceFrom(Builder $query, Point $from): void
    {
        $query
            ->select($query->qualifyColumn('*'))
            ->selectRaw(
                'round(ST_Distance(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography))::bigint as distance_m',
                [$from->longitude, $from->latitude],
            );
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function orderByDistance(Builder $query, Point $from): void
    {
        $query->orderByRaw(
            'ST_Distance(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography)',
            [$from->longitude, $from->latitude],
        );
    }
}
