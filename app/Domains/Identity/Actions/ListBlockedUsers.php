<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use Illuminate\Contracts\Pagination\CursorPaginator;

/**
 * The accounts a resident blocked, the latest first, so they can lift a block.
 */
final readonly class ListBlockedUsers
{
    public const int PAGE_SIZE = 20;

    /**
     * @return CursorPaginator<int, UserBlock>
     */
    public function handle(User $blocker): CursorPaginator
    {
        return $blocker->blocks()->with('blocked.media')->orderByDesc('id')->cursorPaginate(self::PAGE_SIZE);
    }
}
