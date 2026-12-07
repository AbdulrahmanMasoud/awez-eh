<?php

declare(strict_types=1);

namespace App\Domains\Places\Data;

use App\Domains\Places\Enums\PlaceSort;
use App\Support\Geo\Point;
use App\Support\Search\ListSearch;
use Spatie\LaravelData\Data;

/**
 * The filters and the order of GET /api/v1/places. A parent category includes its subcategories;
 * `near` keeps the places within `radiusMeters` of the point.
 */
final class PlaceFilters extends Data
{
    public function __construct(
        public readonly ?string $categoryId,
        public readonly ?string $districtId,
        public readonly ?Point $near,
        public readonly ?int $radiusMeters,
        public readonly bool $openNow,
        public readonly ?bool $delivers,
        public readonly bool $hasOffers,
        public readonly PlaceSort $sort,
        public readonly ?ListSearch $search = null,
    ) {}
}
