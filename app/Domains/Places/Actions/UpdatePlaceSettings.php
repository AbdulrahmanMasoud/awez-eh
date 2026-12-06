<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Actions\SaveSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Places\Settings\PlaceSettings;

/**
 * An admin changes the places' limits (إعدادات الأماكن). Only the values that changed are saved
 * and logged, before and after.
 */
final readonly class UpdatePlaceSettings
{
    public function __construct(
        private PlaceSettings $settings,
        private SaveSettings $saveSettings,
    ) {}

    /**
     * @param  array<string, int>  $values
     */
    public function handle(User $admin, array $values): PlaceSettings
    {
        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values);

        return $this->settings;
    }
}
