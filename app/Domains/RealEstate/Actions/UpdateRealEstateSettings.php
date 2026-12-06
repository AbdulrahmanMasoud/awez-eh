<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Actions;

use App\Domains\Identity\Actions\SaveSettings;
use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Settings\RealEstateSettings;

/**
 * A super admin changes the limits on residents' listings (إعدادات العقارات). The values that
 * changed are written in the activity log, before and after; saving the same values writes nothing.
 */
final readonly class UpdateRealEstateSettings
{
    public function __construct(
        private RealEstateSettings $settings,
        private SaveSettings $saveSettings,
    ) {}

    /**
     * @param  array<string, int>  $values  Property names of RealEstateSettings and their new values.
     */
    public function handle(User $admin, array $values): RealEstateSettings
    {
        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values);

        return $this->settings;
    }
}
