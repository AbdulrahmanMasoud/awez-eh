<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Services\Enums\VerificationAction;
use App\Domains\Services\Models\Provider;

/**
 * A moderator refuses a verification request, with the reason the craftsman reads. They may ask again.
 */
final readonly class RejectVerification
{
    public function __construct(private DecideVerification $decideVerification) {}

    public function handle(Provider $provider, User $moderator, string $reason): Provider
    {
        return $this->decideVerification->handle($provider, VerificationAction::Reject, $moderator, $reason);
    }
}
