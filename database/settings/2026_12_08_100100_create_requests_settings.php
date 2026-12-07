<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * RequestsSettings' defaults (task 013's brief). Admins change them in the panel afterwards.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('requests', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('expires_after_days', 7);
            $blueprint->add('open_requests_per_account', 3);
            $blueprint->add('new_requests_per_day', 5);
            $blueprint->add('match_radius_km', 5);
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('requests', function (SettingsBlueprint $blueprint): void {
            $blueprint->delete('expires_after_days');
            $blueprint->delete('open_requests_per_account');
            $blueprint->delete('new_requests_per_day');
            $blueprint->delete('match_radius_km');
        });
    }
};
