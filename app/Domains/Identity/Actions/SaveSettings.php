<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use Closure;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelSettings\Settings;

/**
 * Saves a group of settings an admin changed, the same way for every group: only the values that
 * differ are written, and they are logged before and after (AdminLog::recordSettings); saving the
 * same values writes nothing. Each domain's own Action (UpdateMediaSettings, ...) calls it for
 * its own settings class.
 */
final readonly class SaveSettings
{
    /**
     * @param  array<string, mixed>  $current  The group's values now, by property name.
     * @param  array<string, mixed>  $values  The values the admin sent; names the group does not have are left out.
     * @param  (Closure(array<string, mixed>): array<string, mixed>)|null  $forLog  Rewrites what is logged, for a group holding a secret or personal data (SignInSettings).
     */
    public function handle(Settings $settings, User $admin, array $current, array $values, ?Closure $forLog = null): void
    {
        $changed = array_filter(
            array_intersect_key($values, $current),
            fn (mixed $value, string $name): bool => $current[$name] !== $value,
            ARRAY_FILTER_USE_BOTH,
        );

        if ($changed === []) {
            return;
        }

        DB::transaction(function () use ($settings, $admin, $current, $changed, $forLog): void {
            $settings->fill($changed)->save();

            AdminLog::recordSettings($settings::group(), $admin, $this->logged($forLog, array_intersect_key($current, $changed)), $this->logged($forLog, $changed));
        });
    }

    /**
     * @param  (Closure(array<string, mixed>): array<string, mixed>)|null  $forLog
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function logged(?Closure $forLog, array $values): array
    {
        return $forLog instanceof Closure ? $forLog($values) : $values;
    }
}
