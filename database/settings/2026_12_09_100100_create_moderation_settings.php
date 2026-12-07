<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * ModerationSettings' defaults (task 014's brief). Admins change them in the panel afterwards.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('moderation', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('reports_per_day', 10);
            $blueprint->add('hide_after_reports', 3);
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('moderation', function (SettingsBlueprint $blueprint): void {
            $blueprint->delete('reports_per_day');
            $blueprint->delete('hide_after_reports');
        });
    }
};
