<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Support;

use App\Domains\Identity\Models\User;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Models\NotificationMute;

/**
 * Reads which groups an account muted.
 */
final readonly class NotificationPreferences
{
    public function muted(User $user, NotificationGroup $group): bool
    {
        return NotificationMute::query()->whereBelongsTo($user)->where('group', $group)->exists();
    }

    /**
     * Every group with whether its push is on.
     *
     * @return array<string, bool>
     */
    public function push(User $user): array
    {
        $muted = NotificationMute::query()->whereBelongsTo($user)->pluck('group')
            ->map(static fn (mixed $group): ?string => $group instanceof NotificationGroup ? $group->value : null)
            ->all();

        $push = [];

        foreach (NotificationGroup::cases() as $group) {
            $push[$group->value] = ! in_array($group->value, $muted, true);
        }

        return $push;
    }
}
