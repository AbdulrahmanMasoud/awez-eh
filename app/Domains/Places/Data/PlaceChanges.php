<?php

declare(strict_types=1);

namespace App\Domains\Places\Data;

use App\Support\Geo\Point;
use App\Support\PhoneNumber;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * What PATCH /api/v1/places/{id} changes: only the fields sent. `photos`, when sent, is the whole
 * ordered list (media ids it keeps and upload ids it adds); `logo` and `cover` are an upload's id,
 * the id of the picture already there, or null to remove it.
 */
final class PlaceChanges extends Data
{
    /**
     * @param  list<string>|Optional  $photos
     */
    public function __construct(
        public readonly string|Optional $name,
        public readonly string|Optional|null $description,
        public readonly string|Optional $categoryId,
        public readonly string|Optional $districtId,
        public readonly string|Optional|null $addressNote,
        public readonly Point|Optional $location,
        public readonly PhoneNumber|Optional|null $phone,
        public readonly PhoneNumber|Optional|null $whatsapp,
        public readonly bool|Optional $delivers,
        public readonly string|Optional|null $logo,
        public readonly string|Optional|null $cover,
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
            'name' => $this->name,
            'description' => $this->description,
            'place_category_id' => $this->categoryId,
            'district_id' => $this->districtId,
            'address_note' => $this->addressNote,
            'location' => $this->location,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'delivers' => $this->delivers,
        ], fn (mixed $value): bool => ! $value instanceof Optional);
    }
}
