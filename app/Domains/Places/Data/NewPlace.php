<?php

declare(strict_types=1);

namespace App\Domains\Places\Data;

use App\Support\Geo\Point;
use App\Support\PhoneNumber;
use Spatie\LaravelData\Data;

/**
 * What POST /api/v1/places creates. The photos are ids of the owner's own uploads; the hours are
 * the whole week.
 */
final class NewPlace extends Data
{
    /**
     * @param  list<string>  $photos
     * @param  list<OpeningShift>  $hours
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $description,
        public readonly string $categoryId,
        public readonly string $districtId,
        public readonly ?string $addressNote,
        public readonly Point $location,
        public readonly ?PhoneNumber $phone,
        public readonly ?PhoneNumber $whatsapp,
        public readonly bool $delivers,
        public readonly ?string $logo,
        public readonly ?string $cover,
        public readonly array $photos,
        public readonly array $hours,
        public readonly bool $submit,
    ) {}

    /**
     * The place's own columns (not its owner, city, status, hours or photos).
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'place_category_id' => $this->categoryId,
            'district_id' => $this->districtId,
            'address_note' => $this->addressNote,
            'location' => $this->location,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'delivers' => $this->delivers,
        ];
    }
}
