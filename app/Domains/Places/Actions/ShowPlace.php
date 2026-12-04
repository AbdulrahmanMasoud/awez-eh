<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Places\Models\Place;
use App\Domains\Places\Support\PlaceRelations;
use Carbon\CarbonImmutable;

/**
 * A place with everything its page shows beside it: pictures, hours, items in the owner's order
 * and the offers running at the moment. Who may see it is the caller's policy check.
 */
final readonly class ShowPlace
{
    public function handle(Place $place, CarbonImmutable $now): Place
    {
        return $place->load(PlaceRelations::shown($now));
    }
}
