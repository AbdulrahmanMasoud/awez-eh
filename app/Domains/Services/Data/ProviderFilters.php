<?php

declare(strict_types=1);

namespace App\Domains\Services\Data;

use App\Domains\Services\Enums\ProviderBadge;
use App\Domains\Services\Enums\ProviderSort;
use App\Support\Geo\Point;
use App\Support\Search\ListSearch;
use Spatie\LaravelData\Data;

/**
 * The filters and the order of GET /api/v1/providers. `near` keeps the craftsmen whose own
 * service radius reaches that point.
 */
final class ProviderFilters extends Data
{
    /**
     * @param  list<string>  $tradeIds
     */
    public function __construct(
        public readonly array $tradeIds,
        public readonly ?string $districtId,
        public readonly ?bool $verified,
        public readonly ?Point $near,
        public readonly ProviderSort $sort,
        public readonly ?ListSearch $search = null,
        public readonly ?ProviderBadge $badge = null,
    ) {}
}
