<?php

declare(strict_types=1);

namespace App\Domains\Services\Data;

use App\Support\Geo\Point;
use Spatie\LaravelData\Data;

/**
 * What POST /api/v1/me/provider creates. The trades are 1 to 5 ids with one of them primary; the
 * prices are the whole ordered list; the photos are ids of the craftsman's own uploads.
 */
final class NewProvider extends Data
{
    /**
     * @param  list<string>  $tradeIds
     * @param  list<ProviderPriceLine>  $prices
     * @param  list<string>  $workPhotos
     */
    public function __construct(
        public readonly string $displayName,
        public readonly ?string $bio,
        public readonly array $tradeIds,
        public readonly string $primaryTradeId,
        public readonly array $prices,
        public readonly string $districtId,
        public readonly Point $location,
        public readonly int $serviceRadiusMeters,
        public readonly ?int $yearsExperience,
        public readonly ?string $avatar,
        public readonly array $workPhotos,
        public readonly bool $submit,
    ) {}

    /**
     * The profile's own columns (not its owner, city, status, lists or photos).
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'display_name' => $this->displayName,
            'bio' => $this->bio,
            'district_id' => $this->districtId,
            'location' => $this->location,
            'service_radius_m' => $this->serviceRadiusMeters,
            'years_experience' => $this->yearsExperience,
        ];
    }
}
