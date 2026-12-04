<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Places\Settings\PlaceSettings;
use Illuminate\Support\Facades\DB;

/**
 * An admin changes the places' limits (إعدادات الأماكن). Only the values that changed are saved
 * and logged, before and after.
 */
final readonly class UpdatePlaceSettings
{
    public function __construct(private PlaceSettings $settings) {}

    /**
     * @param  array<string, int>  $values
     */
    public function handle(User $admin, array $values): PlaceSettings
    {
        $before = $this->settings->values();
        $changed = array_filter(
            array_intersect_key($values, $before),
            fn (int $value, string $name): bool => $before[$name] !== $value,
            ARRAY_FILTER_USE_BOTH,
        );

        if ($changed === []) {
            return $this->settings;
        }

        DB::transaction(function () use ($admin, $before, $changed): void {
            $this->settings->fill($changed)->save();
            AdminLog::recordSettings(PlaceSettings::group(), $admin, array_intersect_key($before, $changed), $changed);
        });

        return $this->settings;
    }
}
