<?php

declare(strict_types=1);

namespace App\Domains\Places\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Moderation\Policies\Concerns\AnswersForModeratedContent;
use App\Domains\Places\Models\Place;
use App\Support\AdminArea;
use Illuminate\Auth\Access\Response;

/**
 * What a resident may do with a place through the API, and what an admin may do with it in the
 * panel (`mayAdminister` counts only there, DECISIONS 86).
 */
final class PlacePolicy
{
    use AnswersForModeratedContent;

    public function viewAny(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('ViewAny', 'Place'));
    }

    /**
     * In the panel, the admins whose role may. Through the API, published places are public and
     * owners see their own in any status; anything else answers as missing.
     */
    public function view(?User $user, Place $place): Response
    {
        if (AdminArea::isActive()) {
            return $user?->mayAdminister(AdminPermissions::for('View', 'Place')) === true ? Response::allow() : Response::deny();
        }

        return $this->publicOrOwn($user, $place);
    }

    /** Entering a place in the panel (data entry). Through the API every signed-in resident may add their own. */
    public function create(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Create', 'Place'));
    }

    /**
     * Through the API: editing, every owner's move, the hours, items and offers are for the
     * place's own owner. In the panel: the team edits a place only while nobody owns it; an
     * owner's text is theirs (DECISIONS 117).
     */
    public function update(User $user, Place $place): Response
    {
        if (AdminArea::isActive()) {
            return $user->mayAdminister(AdminPermissions::for('Update', 'Place')) && ! $place->hasOwner() ? Response::allow() : Response::deny();
        }

        return $this->ownOnly($user, $place);
    }

    /** The owner's own only. No route deletes a place: it is closed (archived). */
    public function delete(User $user, Place $place): bool
    {
        return $place->isOwnedBy($user);
    }

    /** Claiming a place: a published one only. Whether it still has no owner is the Action's answer (409). */
    public function claim(User $user, Place $place): Response
    {
        return $this->publishedOnly($place);
    }

    public function approve(User $user, Place $place): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Approve', 'Place'));
    }

    /** Rejecting a place waiting for review, and taking down a published one. */
    public function reject(User $user, Place $place): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Reject', 'Place'));
    }

    /** The owner's own number (not the place's public one): whoever may reveal any account's number. */
    public function revealOwnerPhone(User $user, Place $place): bool
    {
        return $user->mayAdminister(AdminPermissions::for('RevealPhone', 'User'));
    }
}
