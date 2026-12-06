<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * MarketplaceSettings' defaults (task 011's brief). Admins change them in the panel afterwards.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('marketplace', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('active_items_per_account', 20);
            $blueprint->add('new_items_per_day', 10);
            $blueprint->add('prohibited_items', [
                ['name_ar' => 'أسلحة', 'name_en' => 'Weapons'],
                ['name_ar' => 'أدوية', 'name_en' => 'Medicines'],
                ['name_ar' => 'حيوانات', 'name_en' => 'Animals'],
                ['name_ar' => 'بضاعة مقلدة', 'name_en' => 'Counterfeit goods'],
            ]);
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('marketplace', function (SettingsBlueprint $blueprint): void {
            $blueprint->delete('active_items_per_account');
            $blueprint->delete('new_items_per_day');
            $blueprint->delete('prohibited_items');
        });
    }
};
