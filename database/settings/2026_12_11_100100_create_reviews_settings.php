<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * ReviewsSettings' defaults (task 016's brief). Admins change them in the panel afterwards.
 */
return new class extends SettingsMigration
{
    private const array DEFAULTS = [
        'review_within_days' => 14,
        'edit_within_hours' => 48,
        'quick_reply_minutes' => 30,
        'quick_reply_sample' => 20,
        'quick_reply_min_answers' => 5,
        'many_jobs_min' => 20,
        'top_rated_min_tenths' => 45,
        'top_rated_min_reviews' => 10,
    ];

    public function up(): void
    {
        $this->migrator->inGroup('reviews', function (SettingsBlueprint $blueprint): void {
            foreach (self::DEFAULTS as $name => $value) {
                $blueprint->add($name, $value);
            }
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('reviews', function (SettingsBlueprint $blueprint): void {
            foreach (array_keys(self::DEFAULTS) as $name) {
                $blueprint->delete($name);
            }
        });
    }
};
