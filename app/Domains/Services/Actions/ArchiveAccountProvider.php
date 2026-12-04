<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;

/**
 * A deleted account's craftsman profile is archived, never deleted: bookings and reviews point
 * at it. The images of its national ID go at once, whatever the verification's state, and a
 * request still waiting is dropped: nobody is left to verify. Called by DeleteAccount.
 */
final readonly class ArchiveAccountProvider
{
    public function handle(User $user): void
    {
        $provider = $user->provider;

        if (! $provider instanceof Provider) {
            return;
        }

        $provider->clearMediaCollection(Provider::VERIFICATION_DOCUMENTS);

        $provider->forceFill([
            'status' => ContentStatus::Archived,
            'verification' => $provider->verification === ProviderVerification::Pending ? ProviderVerification::Unverified : $provider->verification,
        ])->save();
    }
}
