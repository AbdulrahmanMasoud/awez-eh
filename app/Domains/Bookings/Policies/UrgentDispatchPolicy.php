<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Policies;

use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Identity\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * An urgent request is read and answered by the craftsmen who were asked about it, each through
 * their own row: to any other craftsman it does not exist.
 */
final class UrgentDispatchPolicy
{
    public function view(User $user, UrgentDispatch $dispatch): Response
    {
        return $this->isAsked($user, $dispatch) ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, UrgentDispatch $dispatch): Response
    {
        return $this->isAsked($user, $dispatch) ? Response::allow() : Response::denyAsNotFound();
    }

    private function isAsked(User $user, UrgentDispatch $dispatch): bool
    {
        return $dispatch->provider?->user_id === $user->id;
    }
}
