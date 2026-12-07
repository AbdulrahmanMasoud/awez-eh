<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Notifications\AvailabilityEnded;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Availability nobody renewed turns itself off after the hours of the settings, and the craftsman
 * is told. Run again, it finds nobody: each is turned off, and told, once.
 */
final readonly class EndStaleAvailability
{
    public function __construct(
        private UrgentSettings $settings,
        private SetProviderAvailability $setProviderAvailability,
    ) {}

    /**
     * @return int How many were turned off now.
     */
    public function handle(): int
    {
        $ended = 0;

        Provider::query()
            ->where('is_available', true)
            ->where('available_since', '<=', Date::now()->subHours($this->settings->availability_hours))
            ->lazyById()
            ->each(function (Provider $provider) use (&$ended): void {
                $ended += $this->end($provider) ? 1 : 0;
            });

        return $ended;
    }

    private function end(Provider $provider): bool
    {
        return DB::transaction(function () use ($provider): bool {
            $locked = Provider::query()->whereKey($provider->id)->lockForUpdate()->sole();

            // Renewed while this ran.
            if (! $locked->is_available || $locked->available_since?->greaterThan(Date::now()->subHours($this->settings->availability_hours))) {
                return false;
            }

            $this->setProviderAvailability->turnOff($locked);

            $owner = $locked->user;
            if ($owner instanceof User) {
                $owner->notify(new AvailabilityEnded($locked->id, $this->settings->availability_hours));
            }

            return true;
        });
    }
}
