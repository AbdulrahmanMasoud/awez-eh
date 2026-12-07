<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Actions;

use App\Domains\Identity\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Notifications\DatabaseNotification;

/**
 * An account's notifications, newest first.
 */
final readonly class ListNotifications
{
    public const int PAGE_SIZE = 20;

    /**
     * @return CursorPaginator<int, DatabaseNotification>
     */
    public function handle(User $user): CursorPaginator
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(self::PAGE_SIZE);
    }
}
