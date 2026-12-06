<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Geography\Actions\ListDistrictOptions;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Settings\MarketplaceSettings;
use Illuminate\Support\Facades\Cache;

/**
 * What the app offers when browsing or listing used items: the categories and the conditions with
 * both labels and their icons, the districts, and what may not be sold here. Cached until an
 * admin changes a district or the marketplace's settings (MarketplaceServiceProvider and
 * UpdateMarketplaceSettings forget it).
 */
final readonly class ShowMarketplaceOptions
{
    public const string CACHE_KEY = 'marketplace:options';

    public function __construct(
        private ListDistrictOptions $listDistrictOptions,
        private MarketplaceSettings $settings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        /** @var array<string, mixed> */
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => [
            'categories' => array_map(fn (UsedItemCategory $category): array => [
                'value' => $category->value,
                'label_ar' => $category->label('ar'),
                'label_en' => $category->label('en'),
                'icon' => $category->icon(),
            ], UsedItemCategory::cases()),
            'conditions' => array_map(fn (ItemCondition $condition): array => [
                'value' => $condition->value,
                'label_ar' => $condition->label('ar'),
                'label_en' => $condition->label('en'),
                'icon' => $condition->icon(),
            ], ItemCondition::cases()),
            'districts' => $this->listDistrictOptions->handle(),
            'prohibited_items' => $this->settings->prohibited_items,
        ]);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
