<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentAction;

/**
 * The seller brings a paused item back: to the public, or to review if they changed it while it was paused.
 */
final readonly class ResumeUsedItem
{
    public function __construct(private ChangeUsedItemStatus $changeUsedItemStatus) {}

    public function handle(UsedItem $item, User $owner): UsedItem
    {
        return $this->changeUsedItemStatus->handle($item, ContentAction::Resume, $owner);
    }
}
