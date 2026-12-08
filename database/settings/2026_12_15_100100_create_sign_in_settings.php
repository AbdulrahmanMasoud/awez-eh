<?php

declare(strict_types=1);

use App\Support\Deploy\LaunchSwitches;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\App;
use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * SignInSettings' first values (step 4.5), from the environment as it is when the settings are
 * created: a first deploy then passes its own checks, and whoever deploys is not locked out.
 * Admins change them in إعدادات الدخول afterwards.
 */
return new class extends SettingsMigration
{
    private const array NAMES = ['google', 'apple', 'phone', 'confirmation', 'static_code_hash', 'static_code_length', 'static_code_numbers', 'static_code_any_number', 'static_code_until'];

    public function up(): void
    {
        $first = LaunchSwitches::firstValues(resolve(Repository::class), App::environment());

        $this->migrator->inGroup('sign_in', function (SettingsBlueprint $blueprint) use ($first): void {
            $blueprint->add('google', $first->google);
            $blueprint->add('apple', $first->apple);
            $blueprint->add('phone', true);
            $blueprint->add('confirmation', $first->confirmation);
            $blueprint->add('static_code_hash');
            $blueprint->add('static_code_length');
            $blueprint->add('static_code_numbers', []);
            $blueprint->add('static_code_any_number', false);
            $blueprint->add('static_code_until');
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('sign_in', function (SettingsBlueprint $blueprint): void {
            foreach (self::NAMES as $name) {
                $blueprint->delete($name);
            }
        });
    }
};
