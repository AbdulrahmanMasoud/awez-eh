<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use Illuminate\Database\Eloquent\Collection;

/**
 * A place is searched by the names of its category and of the category above it: when an admin
 * renames a category, the search text of its places, and of its subcategories' places, follows.
 * A chunk at a time; running it again changes nothing.
 */
final readonly class SyncSearchTextOfPlaceCategory
{
    private const int CHUNK = 500;

    public function handle(PlaceCategory $category): void
    {
        Place::query()
            ->inCategory($category->id)
            ->chunkById(self::CHUNK, function (Collection $places): void {
                $places->each(fn (Place $place): bool => $place->syncSearchText());
            });
    }
}
