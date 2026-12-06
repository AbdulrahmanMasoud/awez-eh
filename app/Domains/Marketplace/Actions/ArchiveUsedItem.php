<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentAction;

/**
 * The seller closes an item they no longer sell.
 */
final readonly class ArchiveUsedItem
{
    public function __construct(private ChangeUsedItemStatus $changeUsedItemStatus) {}

    public function handle(UsedItem $item, User $owner): UsedItem
    {
        return $this->changeUsedItemStatus->handle($item, ContentAction::Archive, $owner);
    }
}
