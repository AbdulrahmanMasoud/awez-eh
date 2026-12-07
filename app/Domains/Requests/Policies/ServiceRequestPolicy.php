<?php

declare(strict_types=1);

namespace App\Domains\Requests\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Identity\Support\Blocks;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\ServiceRequest;
use App\Support\AdminArea;
use Illuminate\Auth\Access\Response;

/**
 * What a resident may do with a request through the API, and what an admin may do with it in the
 * panel (`mayAdminister` counts only there, DECISIONS 86).
 *
 * Through the API a request is read by its owner always and, while it is open, by the accounts
 * it was matched to; a request of a public area (marketplace, other) by every signed-in resident.
 * A request its reports hid, or one with a block between its owner and the reader, is read by
 * its owner alone. To anyone else it answers as missing: a craftsman who was not matched cannot read a services
 * request, even with its id.
 */
final class ServiceRequestPolicy
{
    /** الطلبات in the panel: every request, or the real-estate ones only for the sales team. */
    public function viewAny(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('ViewAny', 'ServiceRequest'))
            || $user->mayAdminister(AdminPermissions::for('ViewRealEstate', 'ServiceRequest'));
    }

    public function view(?User $user, ServiceRequest $request): Response
    {
        if (AdminArea::isActive()) {
            return $this->administers($user, $request) ? Response::allow() : Response::deny();
        }

        return $this->reads($user, $request) ? Response::allow() : Response::denyAsNotFound();
    }

    /** A request is written by a resident, through the API: never in the panel. */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ServiceRequest $request): bool
    {
        return $request->isOwnedBy($user);
    }

    public function delete(User $user, ServiceRequest $request): bool
    {
        return $request->isOwnedBy($user);
    }

    /**
     * Closing: the owner's only through the API. Someone who may read it is refused; anyone else
     * is told it does not exist. In the panel, the admins who may close any request.
     */
    public function close(User $user, ServiceRequest $request): Response
    {
        if (AdminArea::isActive()) {
            return $user->mayAdminister(AdminPermissions::for('Close', 'ServiceRequest')) ? Response::allow() : Response::deny();
        }

        if ($request->isOwnedBy($user)) {
            return Response::allow();
        }

        return $this->reads($user, $request) ? Response::deny() : Response::denyAsNotFound();
    }

    /**
     * Replying: whoever may read it, except its owner. Whether it still takes replies is the
     * Action's.
     */
    public function reply(User $user, ServiceRequest $request): Response
    {
        if ($request->isOwnedBy($user)) {
            return Response::deny();
        }

        return $this->reads($user, $request) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Answering as the platform, in the panel: real-estate requests only (the sales team). */
    public function answerAsPlatform(User $user, ServiceRequest $request): bool
    {
        return $request->area === RequestArea::RealEstate
            && $request->isOpen()
            && $user->mayAdminister(AdminPermissions::for('AnswerAsPlatform', 'ServiceRequest'));
    }

    /** Running the matching again, wider, in the panel. */
    public function rematch(User $user, ServiceRequest $request): bool
    {
        return $request->isOpen()
            && ! $request->isPublic()
            && $user->mayAdminister(AdminPermissions::for('Rematch', 'ServiceRequest'));
    }

    private function administers(?User $user, ServiceRequest $request): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return $user->mayAdminister(AdminPermissions::for('View', 'ServiceRequest'))
            || ($request->area === RequestArea::RealEstate && $user->mayAdminister(AdminPermissions::for('ViewRealEstate', 'ServiceRequest')));
    }

    private function reads(?User $user, ServiceRequest $request): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ($request->isOwnedBy($user)) {
            return true;
        }

        return $request->isOpen()
            && ! $request->isHidden()
            && ($request->isPublic() || $request->matches()->where('user_id', $user->id)->exists())
            // With a block between them, whoever blocked, the request is not there: neither is told.
            && ! Blocks::between($request->user_id, $user->id);
    }
}
