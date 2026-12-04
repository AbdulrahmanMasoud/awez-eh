<?php

declare(strict_types=1);

namespace App\Domains\Places\Data;

use Brick\Money\Money;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * An item of a menu or a shelf as its owner writes it. For a new item every field has a value
 * (Optional stands for its default); for an edit, Optional means "leave it as it is". `photo` is
 * an upload's id, the id of the photo already there, or null for none.
 */
final class PlaceItemData extends Data
{
    public function __construct(
        public readonly string|Optional $name,
        public readonly string|Optional|null $description,
        public readonly string|Optional|null $section,
        public readonly Money|Optional|null $price,
        public readonly bool|Optional $isAvailable,
        public readonly string|Optional|null $photo,
    ) {}

    /**
     * The columns sent.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return array_filter([
            'name' => $this->name,
            'description' => $this->description,
            'section' => $this->section,
            'price' => $this->price,
            'is_available' => $this->isAvailable,
        ], fn (mixed $value): bool => ! $value instanceof Optional);
    }
}
