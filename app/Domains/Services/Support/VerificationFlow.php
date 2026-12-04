<?php

declare(strict_types=1);

namespace App\Domains\Services\Support;

use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Enums\VerificationAction;

/**
 * How a craftsman's verification moves: they ask (from unverified, or again after a refusal), and
 * a moderator approves or refuses what waits. Every other move is refused. Pure.
 */
final class VerificationFlow
{
    public function next(ProviderVerification $from, VerificationAction $action): ?ProviderVerification
    {
        return match ($action) {
            VerificationAction::Request => $from === ProviderVerification::Unverified || $from === ProviderVerification::Rejected ? ProviderVerification::Pending : null,
            VerificationAction::Approve => $from === ProviderVerification::Pending ? ProviderVerification::Verified : null,
            VerificationAction::Reject => $from === ProviderVerification::Pending ? ProviderVerification::Rejected : null,
        };
    }

    public function allows(ProviderVerification $from, VerificationAction $action): bool
    {
        return $this->next($from, $action) instanceof ProviderVerification;
    }
}
