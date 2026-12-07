<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Notifications\Models\NotificationMute;

/**
 * An account's notification preferences are its own: the API reads and writes them only through
 * `/me`, and nobody else's are ever shown.
 */
final class NotificationMutePolicy
{
    public function view(User $user, NotificationMute $mute): bool
    {
        return $mute->user()->is($user);
    }

    public function delete(User $user, NotificationMute $mute): bool
    {
        return $mute->user()->is($user);
    }
}
