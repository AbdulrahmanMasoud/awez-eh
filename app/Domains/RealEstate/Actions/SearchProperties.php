<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Support\PropertyRelations;
use App\Support\Search\FoundRows;
use App\Support\Search\SearchTerm;
use App\Support\Search\TextSearch;

/**
 * The best published properties for a term, for the search of everything at once (GET
 * /api/v1/search), with how many match in all. Through Scout (invariant 6); only published rows
 * are read, whatever the engine answered (invariant 9).
 */
final readonly class SearchProperties
{
    public function __construct(private TextSearch $textSearch) {}

    /**
     * @return FoundRows<Property>
     */
    public function handle(SearchTerm $term, int $limit, ?User $viewer = null): FoundRows
    {
        $hits = $this->textSearch->hits(Property::class, $term, $limit);

        return FoundRows::inOrder($hits, Property::query()->published()->notBlockedBy($viewer)->foundBy($hits)->with(PropertyRelations::SHOWN)->get());
    }
}
