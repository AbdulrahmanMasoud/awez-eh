<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Listeners;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Events\ContentStatusChanged;
use App\Domains\Moderation\Notifications\ContentReviewed;

/**
 * The owner hears of every review of their content: approved, rejected, or taken down. Each
 * domain extends it with where its owner is found and which notification they get, and subscribes
 * it to its own three events.
 */
abstract class NotifyOwnerOfReview
{
    private const array REVIEWS = [ContentAction::Approve, ContentAction::Reject, ContentAction::TakeDown];

    final public function handle(ContentStatusChanged $event): void
    {
        if (! in_array($event->action, self::REVIEWS, true)) {
            return;
        }

        $this->owner($event->contentId)?->notify($this->notification($event->contentId, $event->action, $event->reason));
    }

    abstract protected function owner(string $contentId): ?User;

    abstract protected function notification(string $contentId, ContentAction $outcome, ?string $reason): ContentReviewed;
}
