<?php

declare(strict_types=1);

namespace App\Domains\Places\Events;

use App\Domains\Places\Enums\ClaimStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A moderator approved or refused a resident's claim of a place.
 */
final readonly class PlaceClaimDecided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $claimId,
        public ClaimStatus $status,
        public ?string $reason = null,
    ) {}
}
