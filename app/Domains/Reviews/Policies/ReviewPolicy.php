<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Reviews\Models\Review;
use App\Domains\Services\Models\Provider;
use App\Support\AdminArea;
use Illuminate\Auth\Access\Response;

/**
 * What a resident may do with a review through the API: everyone sees it unless a moderator hid
 * it, the reviewer always sees it, only the reviewer changes it, and only the craftsman it is
 * about answers it. In the panel, moderators list, hide and restore (التقييمات).
 */
final class ReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('ViewAny', 'Review'));
    }

    public function view(?User $user, Review $review): bool
    {
        if (AdminArea::isActive()) {
            return $user instanceof User && $user->mayAdminister(AdminPermissions::for('ViewAny', 'Review'));
        }

        return ! $review->is_hidden || $review->reviewer()->is($user);
    }

    /** A review comes from a completed booking, through the API: never in the panel. */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Review $review): Response
    {
        return ! AdminArea::isActive() && $review->reviewer()->is($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, Review $review): bool
    {
        return ! AdminArea::isActive() && $review->reviewer()->is($user);
    }

    /** Answering it: the craftsman it is about, while it shows. */
    public function reply(User $user, Review $review): Response
    {
        $provider = $review->reviewable;

        return ! $review->is_hidden && $provider instanceof Provider && $provider->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** Hiding and restoring, in the panel, with a reason. */
    public function hide(User $user, Review $review): bool
    {
        return $user->mayAdminister(AdminPermissions::for('Hide', 'Review'));
    }
}
