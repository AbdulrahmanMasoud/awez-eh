<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Policies\Concerns;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Contracts\ModeratedContent;
use Illuminate\Auth\Access\Response;

/**
 * What a resident may do with moderated content through the API, the same for every kind
 * (invariant 1): published content is public, an owner sees and changes their own in any status,
 * and anything else answers as missing, because an unpublished row's id says nothing.
 */
trait AnswersForModeratedContent
{
    /** Reading it: published, or the reader's own. */
    protected function publicOrOwn(?User $user, ModeratedContent $content): Response
    {
        return $this->isPublic($content) || $content->isOwnedBy($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** Editing it and every owner's move: someone else's published content is refused, unpublished is missing. */
    protected function ownOnly(User $user, ModeratedContent $content): Response
    {
        if ($content->isOwnedBy($user)) {
            return Response::allow();
        }

        return $this->isPublic($content) ? Response::deny() : Response::denyAsNotFound();
    }

    /** Asking for the owner's number: of published content only. */
    protected function publishedOnly(ModeratedContent $content): Response
    {
        return $this->isPublic($content) ? Response::allow() : Response::denyAsNotFound();
    }

    private function isPublic(ModeratedContent $content): bool
    {
        return $content->contentState()->status->isPublic();
    }
}
