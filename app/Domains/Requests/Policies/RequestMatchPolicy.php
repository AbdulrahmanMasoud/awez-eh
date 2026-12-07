<?php

declare(strict_types=1);

namespace App\Domains\Requests\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Models\RequestMatch;

/**
 * A match is read by the account it was made for, through its feed (GET /requests/for-me), and
 * by nobody else: not even the request's owner learns who was told. No route changes or deletes
 * one. Admins read matches on a request's page in Filament, under the request's own rules.
 */
final class RequestMatchPolicy
{
    public function view(User $user, RequestMatch $match): bool
    {
        return $match->user()->is($user);
    }

    public function update(User $user, RequestMatch $match): bool
    {
        return false;
    }

    public function delete(User $user, RequestMatch $match): bool
    {
        return false;
    }
}
