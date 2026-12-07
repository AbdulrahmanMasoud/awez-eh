<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * UrgentSettings' defaults (task 018's brief). Admins change them in the panel afterwards.
 */
return new class extends SettingsMigration
{
    private const array DEFAULTS = [
        'availability_hours' => 8,
        'require_verified' => true,
        'offer_window_seconds' => 180,
        'providers_per_round' => 3,
        'max_rounds' => 3,
        'min_eta_minutes' => 10,
        'max_eta_minutes' => 90,
        'requests_per_day' => 3,
        'expire_minutes' => 30,
    ];

    public function up(): void
    {
        $this->migrator->inGroup('urgent', function (SettingsBlueprint $blueprint): void {
            foreach (self::DEFAULTS as $name => $value) {
                $blueprint->add($name, $value);
            }
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('urgent', function (SettingsBlueprint $blueprint): void {
            foreach (array_keys(self::DEFAULTS) as $name) {
                $blueprint->delete($name);
            }
        });
    }
};
