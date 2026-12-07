<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Data;

use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Enums\UsedItemSort;
use App\Support\Geo\Point;
use App\Support\Search\ListSearch;
use Brick\Money\Money;
use Spatie\LaravelData\Data;

/**
 * The public list's filters and order (GET /api/v1/used-items), built from the validated query.
 * Null and an empty list mean "any".
 */
final class UsedItemFilters extends Data
{
    /**
     * @param  list<UsedItemCategory>  $categories
     */
    public function __construct(
        public readonly array $categories = [],
        public readonly ?ItemCondition $condition = null,
        public readonly ?Money $priceMin = null,
        public readonly ?Money $priceMax = null,
        public readonly ?bool $negotiable = null,
        public readonly ?string $districtId = null,
        public readonly ?Point $near = null,
        public readonly ?int $radiusMeters = null,
        public readonly UsedItemSort $sort = UsedItemSort::Newest,
        public readonly ?ListSearch $search = null,
    ) {}
}
