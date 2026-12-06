<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Data;

use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Support\Geo\Point;
use Brick\Money\Money;
use Spatie\LaravelData\Data;

/**
 * A used item a resident lists through POST /api/v1/used-items, built from the validated request.
 * Its status, its seller and its view count are never here.
 */
final class NewUsedItem extends Data
{
    /**
     * @param  list<string>  $photos  Pending upload ids, in the order the resident chose.
     */
    public function __construct(
        public readonly UsedItemCategory $category,
        public readonly string $title,
        public readonly string $description,
        public readonly Money $price,
        public readonly bool $negotiable,
        public readonly ItemCondition $condition,
        public readonly string $districtId,
        public readonly ?Point $location,
        public readonly array $photos,
        public readonly bool $submit,
    ) {}

    /**
     * The item's own columns (not its seller, city, status or photos).
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'category' => $this->category,
            'title' => $this->title,
            'description' => $this->description,
            'price' => $this->price,
            'negotiable' => $this->negotiable,
            'condition' => $this->condition,
            'district_id' => $this->districtId,
            'location' => $this->location,
        ];
    }
}
