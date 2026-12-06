<?php

declare(strict_types=1);

namespace App\Domains\Search\Data;

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Search\Support\ReferenceName;
use App\Domains\Services\Models\Provider;
use App\Support\Search\FoundRows;
use App\Support\Search\SearchTerm;
use Illuminate\Database\Eloquent\Model;
use Spatie\LaravelData\Data;

/**
 * What one search of everything found: the names to offer first (trades, categories of places,
 * districts), then the best of each kind of content, each group with how many matched in all.
 */
final class SearchResults extends Data
{
    /**
     * @param  list<ReferenceName>  $trades
     * @param  list<ReferenceName>  $placeCategories
     * @param  list<ReferenceName>  $districts
     * @param  FoundRows<Property>|FoundRows<Model>  $properties
     * @param  FoundRows<Provider>|FoundRows<Model>  $providers
     * @param  FoundRows<Place>|FoundRows<Model>  $places
     * @param  FoundRows<UsedItem>|FoundRows<Model>  $usedItems
     */
    public function __construct(
        public readonly SearchTerm $term,
        public readonly array $trades,
        public readonly int $tradesTotal,
        public readonly array $placeCategories,
        public readonly int $placeCategoriesTotal,
        public readonly array $districts,
        public readonly int $districtsTotal,
        public readonly FoundRows $properties,
        public readonly FoundRows $providers,
        public readonly FoundRows $places,
        public readonly FoundRows $usedItems,
    ) {}

    public static function nothing(SearchTerm $term): self
    {
        return new self($term, [], 0, [], 0, [], 0, FoundRows::none(), FoundRows::none(), FoundRows::none(), FoundRows::none());
    }

    /** How much content matched, of every kind. */
    public function contentTotal(): int
    {
        return $this->properties->total + $this->providers->total + $this->places->total + $this->usedItems->total;
    }
}
