<?php

declare(strict_types=1);

namespace App\Domains\Services\Data;

use App\Support\Geo\Point;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * What PATCH /api/v1/me/provider changes: only the fields sent. Each list, when sent, is the whole
 * list: the trades with their primary, the prices in order, the work photos in order (media ids
 * it keeps and upload ids it adds). `avatar` is an upload's id, the current picture's id, or null
 * to remove it.
 */
final class ProviderChanges extends Data
{
    /**
     * @param  list<string>|Optional  $tradeIds
     * @param  list<ProviderPriceLine>|Optional  $prices
     * @param  list<string>|Optional  $workPhotos
     */
    public function __construct(
        public readonly string|Optional $displayName,
        public readonly string|Optional|null $bio,
        public readonly array|Optional $tradeIds,
        public readonly string|Optional $primaryTradeId,
        public readonly array|Optional $prices,
        public readonly string|Optional $districtId,
        public readonly Point|Optional $location,
        public readonly int|Optional $serviceRadiusMeters,
        public readonly int|Optional|null $yearsExperience,
        public readonly string|Optional|null $avatar,
        public readonly array|Optional $workPhotos,
    ) {}

    /**
     * The columns to change.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return array_filter([
            'display_name' => $this->displayName,
            'bio' => $this->bio,
            'district_id' => $this->districtId,
            'location' => $this->location,
            'service_radius_m' => $this->serviceRadiusMeters,
            'years_experience' => $this->yearsExperience,
        ], fn (mixed $value): bool => ! $value instanceof Optional);
    }
}
