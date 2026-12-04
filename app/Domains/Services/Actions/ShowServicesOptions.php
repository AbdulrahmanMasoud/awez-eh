<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Geography\Actions\ListDistrictOptions;
use App\Domains\Services\Enums\PriceUnit;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Illuminate\Support\Facades\Cache;

/**
 * What the app offers when looking for a craftsman or writing a profile: the active trades with
 * both names and their icons, the price units with both labels, the districts, and the limits of
 * a profile. Cached until an admin changes a trade or a district (ServicesServiceProvider forgets it).
 */
final readonly class ShowServicesOptions
{
    public const string CACHE_KEY = 'services:options';

    private const int METERS_PER_KILOMETER = 1000;

    public function __construct(private ListDistrictOptions $listDistrictOptions) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        /** @var array<string, mixed> */
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => [
            'trades' => Trade::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (Trade $trade): array => [
                    'id' => $trade->id,
                    'slug' => $trade->slug,
                    'name_ar' => $trade->name_ar,
                    'name_en' => $trade->name_en,
                    'icon' => $trade->icon,
                ])
                ->values()
                ->all(),
            'units' => array_map(fn (PriceUnit $unit): array => [
                'value' => $unit->value,
                'label_ar' => (string) __("services.units.{$unit->value}", [], 'ar'),
                'label_en' => (string) __("services.units.{$unit->value}", [], 'en'),
            ], PriceUnit::cases()),
            'districts' => $this->listDistrictOptions->handle(),
            'limits' => [
                'trades' => Provider::MAX_TRADES,
                'service_radius_km' => [
                    'min' => intdiv(Provider::MIN_SERVICE_RADIUS_METERS, self::METERS_PER_KILOMETER),
                    'max' => intdiv(Provider::MAX_SERVICE_RADIUS_METERS, self::METERS_PER_KILOMETER),
                ],
            ],
        ]);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
