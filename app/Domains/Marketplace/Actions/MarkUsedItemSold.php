<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentAction;

/**
 * The seller sold it: the item leaves the public list for good and stays in their own.
 */
final readonly class MarkUsedItemSold
{
    public function __construct(private ChangeUsedItemStatus $changeUsedItemStatus) {}

    public function handle(UsedItem $item, User $owner): UsedItem
    {
        return $this->changeUsedItemStatus->handle($item, ContentAction::MarkSold, $owner);
    }
}
