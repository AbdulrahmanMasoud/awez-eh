<?php

declare(strict_types=1);

namespace App\Domains\Places\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * What an admin tunes for places (إعدادات الأماكن): how many offers a place may have that have
 * not ended yet. The default is in database/settings.
 */
final class PlaceSettings extends Settings
{
    public int $active_offers_per_place;

    public static function group(): string
    {
        return 'places';
    }

    /**
     * @return array<string, int>
     */
    public function values(): array
    {
        return [
            'active_offers_per_place' => $this->active_offers_per_place,
        ];
    }
}
