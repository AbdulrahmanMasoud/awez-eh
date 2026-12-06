<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentAction;

/**
 * A moderator refuses a used item waiting for review; the reason is sent to the seller.
 */
final readonly class RejectUsedItem
{
    public function __construct(private ChangeUsedItemStatus $changeUsedItemStatus) {}

    public function handle(UsedItem $item, User $moderator, string $reason): UsedItem
    {
        return $this->changeUsedItemStatus->handle($item, ContentAction::Reject, $moderator, $reason);
    }
}
