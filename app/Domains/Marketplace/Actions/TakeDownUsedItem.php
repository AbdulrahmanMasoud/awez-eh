<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentAction;

/**
 * A moderator takes a published used item off the public list; the reason is sent to the seller.
 */
final readonly class TakeDownUsedItem
{
    public function __construct(private ChangeUsedItemStatus $changeUsedItemStatus) {}

    public function handle(UsedItem $item, User $moderator, string $reason): UsedItem
    {
        return $this->changeUsedItemStatus->handle($item, ContentAction::TakeDown, $moderator, $reason);
    }
}
