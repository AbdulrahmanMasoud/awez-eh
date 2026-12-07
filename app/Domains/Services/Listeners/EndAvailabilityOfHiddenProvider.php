<?php

declare(strict_types=1);

namespace App\Domains\Services\Listeners;

use App\Domains\Services\Actions\SetProviderAvailability;
use App\Domains\Services\Events\ProviderStatusChanged;
use App\Domains\Services\Models\Provider;

/**
 * A profile that is no longer published takes no urgent jobs: paused, archived or taken down, it
 * stops being available.
 */
final readonly class EndAvailabilityOfHiddenProvider
{
    public function __construct(private SetProviderAvailability $setProviderAvailability) {}

    public function handle(ProviderStatusChanged $event): void
    {
        if ($event->to->isPublic()) {
            return;
        }

        $provider = Provider::query()->find($event->contentId);

        if ($provider instanceof Provider) {
            $this->setProviderAvailability->turnOff($provider);
        }
    }
}
