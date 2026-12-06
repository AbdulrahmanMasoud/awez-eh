<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentAction;

/**
 * The seller hides a published item for a while.
 */
final readonly class PauseUsedItem
{
    public function __construct(private ChangeUsedItemStatus $changeUsedItemStatus) {}

    public function handle(UsedItem $item, User $owner): UsedItem
    {
        return $this->changeUsedItemStatus->handle($item, ContentAction::Pause, $owner);
    }
}
