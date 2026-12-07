<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Search;

use App\Domains\Search\Data\SearchResults;
use App\Domains\Search\Support\ReferenceName;
use App\Http\Resources\V1\Marketplace\UsedItemResource;
use App\Http\Resources\V1\Places\PlaceResource;
use App\Http\Resources\V1\RealEstate\PropertyResource;
use App\Http\Resources\V1\Services\ProviderResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One search of everything: the term as it was compared, a hint when nothing of it could be,
 * then each group with its `total` and its best `items`. The names come first (trades,
 * categories of places, districts, as the options show them); the content after, each kind as
 * its own list shows it, so nothing here is shown that the lists do not show.
 *
 * @property SearchResults $resource
 */
final class SearchResultsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $results = $this->resource;

        return [
            ...SearchMeta::fields($results->term),
            'trades' => $this->names($results->trades, $results->tradesTotal),
            'place_categories' => $this->names($results->placeCategories, $results->placeCategoriesTotal),
            'districts' => $this->names($results->districts, $results->districtsTotal),
            'properties' => ['total' => $results->properties->total, 'items' => PropertyResource::collection($results->properties->rows)],
            'providers' => ['total' => $results->providers->total, 'items' => ProviderResource::collection($results->providers->rows)],
            'places' => ['total' => $results->places->total, 'items' => PlaceResource::collection($results->places->rows)],
            'used_items' => ['total' => $results->usedItems->total, 'items' => UsedItemResource::collection($results->usedItems->rows)],
        ];
    }

    /**
     * @param  list<ReferenceName>  $names
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    private function names(array $names, int $total): array
    {
        return ['total' => $total, 'items' => array_map(static fn (ReferenceName $name): array => $name->fields, $names)];
    }
}
