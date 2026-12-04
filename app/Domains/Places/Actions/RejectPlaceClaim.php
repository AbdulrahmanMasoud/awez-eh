<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Models\PlaceClaim;

/**
 * A moderator refuses a claim, with the reason the claimant reads. They may claim again.
 */
final readonly class RejectPlaceClaim
{
    public function __construct(private DecidePlaceClaim $decidePlaceClaim) {}

    public function handle(PlaceClaim $claim, User $moderator, string $reason): PlaceClaim
    {
        return $this->decidePlaceClaim->handle($claim, ClaimStatus::Rejected, $moderator, $reason);
    }
}
