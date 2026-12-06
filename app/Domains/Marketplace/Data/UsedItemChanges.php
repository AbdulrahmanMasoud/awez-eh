<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Data;

use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Support\Geo\Point;
use Brick\Money\Money;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * What PATCH /api/v1/used-items/{id} changes: only the fields sent. A location sent as null
 * removes the pin. `photos`, when sent, is the whole ordered list: media ids it keeps and upload
 * ids it adds.
 */
final class UsedItemChanges extends Data
{
    /**
     * @param  list<string>|Optional  $photos
     */
    public function __construct(
        public readonly UsedItemCategory|Optional $category,
        public readonly string|Optional $title,
        public readonly string|Optional $description,
        public readonly Money|Optional $price,
        public readonly bool|Optional $negotiable,
        public readonly ItemCondition|Optional $condition,
        public readonly string|Optional $districtId,
        public readonly Point|Optional|null $location,
        public readonly array|Optional $photos,
    ) {}

    /**
     * The columns to change.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return array_filter([
            'category' => $this->category,
            'title' => $this->title,
            'description' => $this->description,
            'price' => $this->price,
            'negotiable' => $this->negotiable,
            'condition' => $this->condition,
            'district_id' => $this->districtId,
            'location' => $this->location,
        ], fn (mixed $value): bool => ! $value instanceof Optional);
    }
}
