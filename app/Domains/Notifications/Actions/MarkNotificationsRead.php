<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Actions;

use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\Date;

/**
 * An account marks some of its notifications as read, or all of them. Ids that are not its own
 * change nothing; one already read keeps the time it was first read.
 */
final readonly class MarkNotificationsRead
{
    /**
     * @param  list<string>|null  $ids  null for all
     * @return int how many are still unread
     */
    public function handle(User $user, ?array $ids): int
    {
        $user->unreadNotifications()
            ->when($ids !== null, fn ($notifications) => $notifications->whereIn('id', $ids ?? []))
            ->update(['read_at' => Date::now()]);

        return $user->unreadNotifications()->count();
    }
}
