<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\Services\Events\ProviderBecameUnavailable;
use App\Domains\Services\Exceptions\CannotBeAvailable;
use App\Domains\Services\Models\Provider;
use App\Support\Geo\Point;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Craftsman mode: "I take urgent jobs now, and I am here". Turning it on again renews it and
 * moves the pin. Where the craftsman is now is kept apart from the profile's own location and
 * is forgotten when they turn it off.
 */
final readonly class SetProviderAvailability
{
    public function __construct(private UrgentSettings $settings) {}

    public function handle(Provider $provider, User $owner, bool $available, ?Point $at = null): Provider
    {
        return $available
            ? $this->turnOn($provider, $owner, $at ?? throw new InvalidArgumentException('Being available needs a pin.'))
            : $this->turnOff($provider);
    }

    public function turnOff(Provider $provider): Provider
    {
        return DB::transaction(function () use ($provider): Provider {
            $locked = Provider::query()->whereKey($provider->id)->lockForUpdate()->sole();

            if (! $locked->is_available) {
                return $locked;
            }

            $locked->forceFill([
                'is_available' => false,
                'current_location' => null,
                'current_location_at' => null,
                'available_since' => null,
            ])->save();

            ProviderBecameUnavailable::dispatch($locked->id);

            return $locked;
        });
    }

    private function turnOn(Provider $provider, User $owner, Point $at): Provider
    {
        if ($owner->needsPhone()) {
            throw new PhoneRequired;
        }

        return DB::transaction(function () use ($provider, $at): Provider {
            $locked = Provider::query()->whereKey($provider->id)->lockForUpdate()->sole();

            if (! $locked->contentState()->status->isPublic()) {
                throw new CannotBeAvailable(CannotBeAvailable::NOT_PUBLISHED);
            }

            if ($this->settings->require_verified && ! $locked->isVerified()) {
                throw new CannotBeAvailable(CannotBeAvailable::NOT_VERIFIED);
            }

            $now = Date::now();
            $locked->forceFill([
                'is_available' => true,
                'current_location' => $at,
                'current_location_at' => $now,
                'available_since' => $now,
            ])->save();

            return $locked;
        });
    }
}
