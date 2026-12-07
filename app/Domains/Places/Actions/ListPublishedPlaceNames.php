<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Places\Models\Place;

/**
 * The names of published places, the oldest first, for search to offer while a resident
 * types. Names an admin approved: nothing else of a place is read.
 */
final readonly class ListPublishedPlaceNames
{
    /**
     * @return array<string, string> Names by id.
     */
    public function handle(int $limit): array
    {
        /** @var array<string, string> $names */
        $names = Place::query()->published()->toBase()
            ->orderBy('id')
            ->limit($limit)
            ->pluck('name', 'id')
            ->all();

        return $names;
    }
}
