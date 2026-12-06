<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentAction;

/**
 * The seller sends a draft, or a rejected item they edited, to review.
 */
final readonly class SubmitUsedItem
{
    public function __construct(private ChangeUsedItemStatus $changeUsedItemStatus) {}

    public function handle(UsedItem $item, User $owner): UsedItem
    {
        return $this->changeUsedItemStatus->handle($item, ContentAction::Submit, $owner);
    }
}
