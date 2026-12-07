<?php

declare(strict_types=1);

namespace App\Domains\Search\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Actions\SearchUsedItems;
use App\Domains\Places\Actions\SearchPlaces;
use App\Domains\RealEstate\Actions\SearchProperties;
use App\Domains\Search\Data\SearchResults;
use App\Domains\Search\Enums\SearchArea;
use App\Domains\Search\Support\ReferenceMatcher;
use App\Domains\Search\Support\ReferenceName;
use App\Domains\Search\Support\ReferenceNames;
use App\Domains\Services\Actions\SearchProviders;
use App\Support\Search\SearchTerm;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;

/**
 * One search for the home screen (GET /api/v1/search): the trades, categories of places and
 * districts the term names, then the best few of each kind of content, each group with its
 * total. Every kind is searched by its own domain's Action, published rows only. The search is
 * counted once, with how much content it found: a term that names a trade but finds no craftsman
 * counts as finding nothing, which is what the owner needs to know.
 */
final readonly class SearchEverything
{
    public function __construct(
        private SearchProperties $searchProperties,
        private SearchProviders $searchProviders,
        private SearchPlaces $searchPlaces,
        private SearchUsedItems $searchUsedItems,
        private ReferenceNames $referenceNames,
        private RecordSearch $recordSearch,
    ) {}

    public function handle(SearchTerm $term, CarbonImmutable $now, ?string $searcher = null, ?User $viewer = null): SearchResults
    {
        if ($term->isEmpty()) {
            return SearchResults::nothing($term);
        }

        $limit = Config::integer('awez.search.top_per_area');
        $matcher = new ReferenceMatcher(Config::float('awez.search.similarity_threshold'));
        $trades = $matcher->matching($term->words, $this->referenceNames->trades(), everyWord: false);
        $placeCategories = $matcher->matching($term->words, $this->referenceNames->placeCategories(), everyWord: false);
        $districts = $matcher->matching($term->words, $this->referenceNames->districts(), everyWord: false);

        $results = new SearchResults(
            term: $term,
            trades: $this->first($trades, $limit),
            tradesTotal: count($trades),
            placeCategories: $this->first($placeCategories, $limit),
            placeCategoriesTotal: count($placeCategories),
            districts: $this->first($districts, $limit),
            districtsTotal: count($districts),
            properties: $this->searchProperties->handle($term, $limit, $viewer),
            providers: $this->searchProviders->handle($term, $limit, $viewer),
            places: $this->searchPlaces->handle($term, $limit, $now, $viewer),
            usedItems: $this->searchUsedItems->handle($term, $limit, $viewer),
        );

        $this->recordSearch->handle(SearchArea::All, $term, $results->contentTotal(), $searcher);

        return $results;
    }

    /**
     * @param  list<ReferenceName>  $names
     * @return list<ReferenceName>
     */
    private function first(array $names, int $limit): array
    {
        return array_slice($names, 0, $limit);
    }
}
