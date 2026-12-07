<?php

declare(strict_types=1);

namespace App\Domains\Requests\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Models\RequestReply;
use Illuminate\Auth\Access\Response;

/**
 * What a resident may do with a reply to a request through the API. Admins read replies on a
 * request's page in Filament, under the request's own rules.
 */
final class RequestReplyPolicy
{
    /**
     * A reply is between its author and the owner of the request, who sees it but cannot change it:
     * competitors do not see each other's offers.
     */
    public function view(?User $user, RequestReply $reply): bool
    {
        return $reply->user()->is($user)
            // A hidden reply is its author's alone until a moderator restores it.
            || (! $reply->isHidden() && $reply->request !== null && $reply->request->user()->is($user));
    }

    /**
     * The author's only. The request's owner, who reads it, is refused; to anyone else it does
     * not exist.
     */
    public function update(User $user, RequestReply $reply): Response
    {
        if ($reply->user()->is($user)) {
            return Response::allow();
        }

        return $reply->request?->isOwnedBy($user) === true ? Response::deny() : Response::denyAsNotFound();
    }

    public function delete(User $user, RequestReply $reply): bool
    {
        return $reply->user()->is($user);
    }
}
