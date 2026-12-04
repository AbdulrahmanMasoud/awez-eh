<?php

declare(strict_types=1);

namespace App\Domains\Services\Listeners;

use App\Domains\Services\Events\ProviderVerificationDecided;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Notifications\ProviderVerificationReviewed;

/**
 * A craftsman hears of the decision on their verification request.
 */
final class NotifyProviderOfVerification
{
    public function handle(ProviderVerificationDecided $event): void
    {
        Provider::query()->with('user')->find($event->providerId)?->user?->notify(
            new ProviderVerificationReviewed($event->providerId, $event->verification, $event->reason),
        );
    }
}
