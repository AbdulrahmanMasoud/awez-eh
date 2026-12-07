<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * BookingsSettings' defaults (task 015's brief). Admins change them in the panel afterwards.
 */
return new class extends SettingsMigration
{
    private const array DEFAULTS = [
        'day_starts_at_hour' => 9,
        'day_ends_at_hour' => 21,
        'book_ahead_days' => 30,
        'open_bookings_per_resident' => 5,
        'open_bookings_per_pair' => 1,
        'decline_unanswered_after_hours' => 24,
        'decline_unanswered_before_minutes' => 120,
    ];

    public function up(): void
    {
        $this->migrator->inGroup('bookings', function (SettingsBlueprint $blueprint): void {
            foreach (self::DEFAULTS as $name => $value) {
                $blueprint->add($name, $value);
            }
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('bookings', function (SettingsBlueprint $blueprint): void {
            foreach (array_keys(self::DEFAULTS) as $name) {
                $blueprint->delete($name);
            }
        });
    }
};
