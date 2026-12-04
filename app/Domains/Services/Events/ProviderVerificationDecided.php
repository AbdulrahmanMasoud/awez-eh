<?php

declare(strict_types=1);

namespace App\Domains\Services\Events;

use App\Domains\Services\Enums\ProviderVerification;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A moderator approved or refused a craftsman's verification request.
 */
final readonly class ProviderVerificationDecided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $providerId,
        public ProviderVerification $verification,
        public ?string $reason = null,
    ) {}
}
