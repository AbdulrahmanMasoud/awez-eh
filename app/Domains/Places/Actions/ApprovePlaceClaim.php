<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Models\PlaceClaim;

/**
 * A moderator accepts a claim: the place belongs to the claimant from now on.
 */
final readonly class ApprovePlaceClaim
{
    public function __construct(private DecidePlaceClaim $decidePlaceClaim) {}

    public function handle(PlaceClaim $claim, User $moderator): PlaceClaim
    {
        return $this->decidePlaceClaim->handle($claim, ClaimStatus::Approved, $moderator);
    }
}
