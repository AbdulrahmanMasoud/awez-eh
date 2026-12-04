<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Listeners;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Listeners\NotifyOwnerOfReview as NotifyContentOwnerOfReview;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Notifications\PropertyReviewed;

/**
 * The owner hears of every review of their property: approved, rejected, or taken down.
 */
final class NotifyOwnerOfReview extends NotifyContentOwnerOfReview
{
    protected function owner(string $contentId): ?User
    {
        return Property::query()->with('user')->find($contentId)?->user;
    }

    protected function notification(string $contentId, ContentAction $outcome, ?string $reason): PropertyReviewed
    {
        return new PropertyReviewed($contentId, $outcome, $reason);
    }
}
