<?php

declare(strict_types=1);

namespace App\Domains\Places\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * An offer as its place's owner writes it: what it is and when it runs (UTC). For an edit,
 * Optional means "leave it as it is". `photo` is an upload's id, the id of the photo already
 * there, or null for none.
 */
final class PlaceOfferData extends Data
{
    public function __construct(
        public readonly string|Optional $title,
        public readonly string|Optional|null $description,
        public readonly CarbonImmutable|Optional $startsAt,
        public readonly CarbonImmutable|Optional $endsAt,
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
            'title' => $this->title,
            'description' => $this->description,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
        ], fn (mixed $value): bool => ! $value instanceof Optional);
    }
}
