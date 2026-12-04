<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Models\PlaceClaim;

/**
 * A deleted account's claims: the proof of every one goes at once, whatever its state, and the
 * ones still waiting are withdrawn, since nobody is left to own the place. Decided claims stay as
 * history. Called by DeleteAccount.
 */
final readonly class WithdrawAccountPlaceClaims
{
    public function handle(User $user): void
    {
        foreach ($user->placeClaims()->lazyById() as $claim) {
            if ($claim->status === ClaimStatus::Pending) {
                // Medialibrary deletes the proof with the claim.
                $claim->delete();

                continue;
            }

            $claim->clearMediaCollection(PlaceClaim::PROOF);
        }
    }
}
