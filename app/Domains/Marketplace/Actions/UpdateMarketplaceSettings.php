<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Actions\SaveSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Settings\MarketplaceSettings;

/**
 * An admin changes the marketplace's limits or the list of what may not be sold (إعدادات
 * المستعمل). Only the values that changed are saved and logged, before and after; the app's
 * options are read again afterwards, since they carry the list.
 */
final readonly class UpdateMarketplaceSettings
{
    public function __construct(
        private MarketplaceSettings $settings,
        private SaveSettings $saveSettings,
    ) {}

    /**
     * @param  array<string, mixed>  $values  Property names of MarketplaceSettings and their new values.
     */
    public function handle(User $admin, array $values): MarketplaceSettings
    {
        if (array_key_exists('prohibited_items', $values)) {
            $values['prohibited_items'] = $this->names($values['prohibited_items']);
        }

        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values);

        ShowMarketplaceOptions::forget();

        return $this->settings;
    }

    /**
     * The list as it is stored: both names of each entry, trimmed, in order; an entry missing a
     * name is left out.
     *
     * @return list<array{name_ar: string, name_en: string}>
     */
    private function names(mixed $items): array
    {
        $names = [];

        foreach (is_array($items) ? $items : [] as $item) {
            $arabic = is_array($item) && is_string($item['name_ar'] ?? null) ? trim($item['name_ar']) : '';
            $english = is_array($item) && is_string($item['name_en'] ?? null) ? trim($item['name_en']) : '';

            if ($arabic !== '' && $english !== '') {
                $names[] = ['name_ar' => $arabic, 'name_en' => $english];
            }
        }

        return $names;
    }
}
