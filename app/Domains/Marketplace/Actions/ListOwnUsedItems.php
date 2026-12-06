<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Support\UsedItemRelations;
use Illuminate\Contracts\Pagination\CursorPaginator;

/**
 * A resident's own used items, in every status (the sold ones too), newest first.
 */
final readonly class ListOwnUsedItems
{
    /**
     * @return CursorPaginator<int, UsedItem>
     */
    public function handle(User $owner): CursorPaginator
    {
        return $owner->usedItems()
            ->with(UsedItemRelations::SHOWN)
            ->orderByDesc('id')
            ->cursorPaginate(ListUsedItems::PAGE_SIZE);
    }
}
