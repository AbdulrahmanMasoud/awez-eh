<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Policies\Concerns\AnswersForModeratedContent;
use App\Support\AdminArea;
use Illuminate\Auth\Access\Response;

/**
 * What a resident may do with a used item through the API, and what an admin may do with it in
 * the panel (`mayAdminister` counts only there, DECISIONS 86).
 */
final class UsedItemPolicy
{
    use AnswersForModeratedContent;

    public function viewAny(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('ViewAny', 'UsedItem'));
    }

    /**
     * In the panel, the admins whose role may. Through the API, published items are public and
     * sellers see their own in any status; anything else answers as missing.
     */
    public function view(?User $user, UsedItem $usedItem): Response
    {
        if (AdminArea::isActive()) {
            return $user?->mayAdminister(AdminPermissions::for('View', 'UsedItem')) === true ? Response::allow() : Response::deny();
        }

        return $this->publicOrOwn($user, $usedItem);
    }

    /** A used item is listed by its seller, through the API: never in the panel. */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Editing and every seller's move (submit, pause, resume, sold, archive). Someone else's
     * unpublished item answers as missing, a published one is refused.
     */
    public function update(User $user, UsedItem $usedItem): Response
    {
        return $this->ownOnly($user, $usedItem);
    }

    /** The seller's own only. No route deletes an item: it is closed (sold or archived). */
    public function delete(User $user, UsedItem $usedItem): bool
    {
        return $usedItem->isOwnedBy($user);
    }

    /** Asking for the seller's number: of a published item only. */
    public function contact(User $user, UsedItem $usedItem): Response
    {
        return $this->publishedOnly($usedItem);
    }

    public function approve(User $user, UsedItem $usedItem): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Approve', 'UsedItem'));
    }

    /** Rejecting an item waiting for review, and taking down a published one. */
    public function reject(User $user, UsedItem $usedItem): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Reject', 'UsedItem'));
    }

    /** The seller's full number: whoever may reveal any account's number. */
    public function revealOwnerPhone(User $user, UsedItem $usedItem): bool
    {
        return $user->mayAdminister(AdminPermissions::for('RevealPhone', 'User'));
    }
}
