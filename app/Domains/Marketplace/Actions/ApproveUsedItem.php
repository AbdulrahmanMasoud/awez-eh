<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentAction;

/**
 * A moderator publishes a used item waiting for review.
 */
final readonly class ApproveUsedItem
{
    public function __construct(private ChangeUsedItemStatus $changeUsedItemStatus) {}

    public function handle(UsedItem $item, User $moderator): UsedItem
    {
        return $this->changeUsedItemStatus->handle($item, ContentAction::Approve, $moderator);
    }
}
