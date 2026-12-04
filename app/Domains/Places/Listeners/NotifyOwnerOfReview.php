<?php

declare(strict_types=1);

namespace App\Domains\Places\Listeners;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Listeners\NotifyOwnerOfReview as NotifyContentOwnerOfReview;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Notifications\PlaceReviewed;

/**
 * A place's owner hears of every review of it: approved, rejected, or taken down. A place an
 * admin added has no owner yet, so nobody is told.
 */
final class NotifyOwnerOfReview extends NotifyContentOwnerOfReview
{
    protected function owner(string $contentId): ?User
    {
        return Place::query()->with('user')->find($contentId)?->user;
    }

    protected function notification(string $contentId, ContentAction $outcome, ?string $reason): PlaceReviewed
    {
        return new PlaceReviewed($contentId, $outcome, $reason);
    }
}
