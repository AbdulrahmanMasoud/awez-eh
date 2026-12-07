<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Support\PlaceRelations;
use App\Support\Search\FoundRows;
use App\Support\Search\SearchTerm;
use App\Support\Search\TextSearch;
use Carbon\CarbonImmutable;

/**
 * The best published places for a term, for the search of everything at once (GET
 * /api/v1/search), with how many match in all. Through Scout (invariant 6); only published rows
 * are read, whatever the engine answered (invariant 9).
 */
final readonly class SearchPlaces
{
    public function __construct(private TextSearch $textSearch) {}

    /**
     * @return FoundRows<Place>
     */
    public function handle(SearchTerm $term, int $limit, CarbonImmutable $now, ?User $viewer = null): FoundRows
    {
        $hits = $this->textSearch->hits(Place::class, $term, $limit);

        return FoundRows::inOrder($hits, Place::query()->published()->notBlockedBy($viewer)->foundBy($hits)->with(PlaceRelations::listed($now))->get());
    }
}
