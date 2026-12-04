<?php

declare(strict_types=1);

namespace App\Domains\Places\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Places\Models\PlaceItem;

/**
 * A place's items in the panel: whoever may see places sees them, and whoever may edit places
 * changes them while nobody owns the place (DECISIONS 117). Through the API they are reached
 * through their place, whose own policy answers (PlacePolicy::update), so nothing here allows a
 * resident anything.
 */
final class PlaceItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('ViewAny', 'Place'));
    }

    public function view(User $user, PlaceItem $item): bool
    {
        return $user->mayAdminister(AdminPermissions::for('View', 'Place'));
    }

    /** Whether the place still has no owner is asked where the place is known (the relation manager). */
    public function create(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Update', 'Place'));
    }

    public function update(User $user, PlaceItem $item): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Update', 'Place')) && $item->place?->hasOwner() === false;
    }

    public function delete(User $user, PlaceItem $item): bool
    {
        return $this->update($user, $item);
    }

    public function reorder(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Update', 'Place'));
    }
}
