<?php

declare(strict_types=1);

namespace App\Domains\Services\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Moderation\Policies\Concerns\AnswersForModeratedContent;
use App\Domains\Services\Models\Provider;
use App\Support\AdminArea;
use Illuminate\Auth\Access\Response;

/**
 * What a resident may do with a craftsman's profile through the API, and what an admin may do
 * with it in the panel (`mayAdminister` counts only there, DECISIONS 86).
 */
final class ProviderPolicy
{
    use AnswersForModeratedContent;

    public function viewAny(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('ViewAny', 'Provider'));
    }

    /**
     * In the panel, the admins whose role may. Through the API, published profiles are public and
     * craftsmen see their own in any status; anything else answers as missing.
     */
    public function view(?User $user, Provider $provider): Response
    {
        if (AdminArea::isActive()) {
            return $user?->mayAdminister(AdminPermissions::for('View', 'Provider')) === true ? Response::allow() : Response::deny();
        }

        return $this->publicOrOwn($user, $provider);
    }

    /** A craftsman's profile is made by the craftsman, through the API: never in the panel. */
    public function create(User $user): bool
    {
        return false;
    }

    /** Editing, every owner's move and the verification request: the craftsman's own profile only. */
    public function update(User $user, Provider $provider): Response
    {
        return $this->ownOnly($user, $provider);
    }

    /** The craftsman's own only. No route deletes a profile: it is closed (archived), since bookings and reviews point at it. */
    public function delete(User $user, Provider $provider): bool
    {
        return $provider->isOwnedBy($user);
    }

    /** Asking for the craftsman's number: of a published profile only. */
    public function contact(User $user, Provider $provider): Response
    {
        return $this->publishedOnly($provider);
    }

    public function approve(User $user, Provider $provider): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Approve', 'Provider'));
    }

    /** Rejecting a profile waiting for review, and taking down a published one. */
    public function reject(User $user, Provider $provider): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Reject', 'Provider'));
    }

    /** Deciding a verification request: approving it, refusing it, and opening the ID images. */
    public function verify(User $user, Provider $provider): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Verify', 'Provider'));
    }

    /** The ID images open only for those who decide verification requests (signed links, each logged). */
    public function viewPrivateMedia(User $user, Provider $provider): bool
    {
        return $this->verify($user, $provider);
    }

    /** The craftsman's full number: whoever may reveal any account's number. */
    public function revealOwnerPhone(User $user, Provider $provider): bool
    {
        return $user->mayAdminister(AdminPermissions::for('RevealPhone', 'User'));
    }
}
