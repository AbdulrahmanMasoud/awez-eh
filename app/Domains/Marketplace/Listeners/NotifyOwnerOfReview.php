<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Listeners;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Notifications\UsedItemReviewed;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Listeners\NotifyOwnerOfReview as NotifyContentOwnerOfReview;

/**
 * The seller hears of every review of their used item: approved, rejected, or taken down.
 */
final class NotifyOwnerOfReview extends NotifyContentOwnerOfReview
{
    protected function owner(string $contentId): ?User
    {
        return UsedItem::query()->with('user')->find($contentId)?->user;
    }

    protected function notification(string $contentId, ContentAction $outcome, ?string $reason): UsedItemReviewed
    {
        return new UsedItemReviewed($contentId, $outcome, $reason);
    }
}
