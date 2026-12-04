<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceOffer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * A place's offers: for everyone, the ones running at the moment; for its owner, all of them,
 * the ones still to start and the ended ones included, newest first.
 */
final readonly class ListPlaceOffers
{
    /**
     * @return Collection<int, PlaceOffer>
     */
    public function handle(Place $place, bool $all, CarbonImmutable $now): Collection
    {
        $offers = $place->offers()->with('media');

        return $all
            ? $offers->orderByDesc('starts_at')->orderByDesc('id')->get()
            : $offers->runningAt($now)->orderBy('ends_at')->orderBy('id')->get();
    }
}
