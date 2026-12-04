<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Contracts;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Support\ContentState;

/**
 * A model an admin reviews before the public sees it: a property, a craftsman's profile, a place,
 * a used item. What the shared pieces of moderation ask of it (the Moderated trait answers the
 * owner's questions; each model says its own state).
 */
interface ModeratedContent
{
    /** What ContentStatusMachine needs: the status, the deal (if it can be sold or rented), the flag. */
    public function contentState(): ContentState;

    public function isOwnedBy(?User $user): bool;

    /** The account that owns it, who hears of its reviews. Null for content with no owner yet. */
    public function contentOwner(): ?User;
}
