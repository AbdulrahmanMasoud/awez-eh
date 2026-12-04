<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * A place's menu or shelf, in the owner's order, with each item's photo. Who may see it is the
 * caller's policy check on the place.
 */
final readonly class ListPlaceItems
{
    /**
     * @return Collection<int, PlaceItem>
     */
    public function handle(Place $place): Collection
    {
        return $place->items()->with('media')->get();
    }
}
