<?php

declare(strict_types=1);

namespace App\Domains\Geography\Actions;

use App\Domains\Geography\Models\District;

/**
 * The districts as every domain's filter options list them: by city, then in their order, with
 * both names.
 */
final readonly class ListDistrictOptions
{
    /**
     * @return list<array{id: string, city_id: string, name_ar: string, name_en: string}>
     */
    public function handle(): array
    {
        return array_values(District::query()
            ->orderBy('city_id')
            ->orderBy('sort_order')
            ->get(['id', 'city_id', 'name_ar', 'name_en'])
            ->map(fn (District $district): array => [
                'id' => $district->id,
                'city_id' => $district->city_id,
                'name_ar' => $district->name_ar,
                'name_en' => $district->name_en,
            ])
            ->all());
    }
}
