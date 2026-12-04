<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * PlaceSettings' defaults (task 010's brief). Admins change them in the panel afterwards.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('places', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('active_offers_per_place', 5);
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('places', function (SettingsBlueprint $blueprint): void {
            $blueprint->delete('active_offers_per_place');
        });
    }
};
