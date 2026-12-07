<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Notifications;

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Notifications\ContentReviewed;

/**
 * Tells the seller a moderator approved, rejected or took down their used item, with the reason
 * (`used_item_approve`, `used_item_reject`, `used_item_take_down`).
 */
final class UsedItemReviewed extends ContentReviewed
{
    #[\Override]
    public function route(): string
    {
        return "/used-items/{$this->contentId}";
    }

    protected function kind(): string
    {
        return 'used_item';
    }

    protected function translations(): string
    {
        return 'marketplace.notifications';
    }

    protected function contentTitle(): string
    {
        $title = UsedItem::query()->whereKey($this->contentId)->value('title');

        return is_string($title) ? $title : '';
    }
}
