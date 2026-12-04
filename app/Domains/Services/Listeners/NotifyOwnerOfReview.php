<?php

declare(strict_types=1);

namespace App\Domains\Services\Listeners;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Listeners\NotifyOwnerOfReview as NotifyContentOwnerOfReview;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Notifications\ProviderReviewed;

/**
 * A craftsman hears of every review of their profile: approved, rejected, or taken down.
 */
final class NotifyOwnerOfReview extends NotifyContentOwnerOfReview
{
    protected function owner(string $contentId): ?User
    {
        return Provider::query()->with('user')->find($contentId)?->user;
    }

    protected function notification(string $contentId, ContentAction $outcome, ?string $reason): ProviderReviewed
    {
        return new ProviderReviewed($contentId, $outcome, $reason);
    }
}
