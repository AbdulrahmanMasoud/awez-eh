<?php

declare(strict_types=1);

namespace App\Domains\Places\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Places\Models\PlaceClaim;
use App\Support\AdminArea;

/**
 * A resident sees only their own claims (the API lists them from the token's account). In the
 * panel, the admins whose role may list them, and those who decide them open the proof.
 */
final class PlaceClaimPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('ViewAny', 'PlaceClaim'));
    }

    public function view(User $user, PlaceClaim $claim): bool
    {
        if (AdminArea::isActive()) {
            return $user->mayAdminister(AdminPermissions::for('View', 'PlaceClaim'));
        }

        return $claim->user()->is($user);
    }

    /** A claim is made through the API, by a resident: never in the panel. */
    public function create(User $user): bool
    {
        return false;
    }

    /** A claim is not edited: it is decided. */
    public function update(User $user, PlaceClaim $claim): bool
    {
        return false;
    }

    public function delete(User $user, PlaceClaim $claim): bool
    {
        return false;
    }

    /** Approving or refusing a claim. */
    public function decide(User $user, PlaceClaim $claim): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Decide', 'PlaceClaim'));
    }

    /** The proof opens only for those who decide claims (signed links, each logged). */
    public function viewPrivateMedia(User $user, PlaceClaim $claim): bool
    {
        return $this->decide($user, $claim);
    }
}
