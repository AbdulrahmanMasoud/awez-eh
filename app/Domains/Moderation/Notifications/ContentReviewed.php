<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Notifications;

use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;

/**
 * Tells an owner a moderator approved, rejected or took down their content, with the reason, in
 * the owner's own language (User::preferredLocale). Kept in the database and pushed (step 3.4). Each
 * domain extends it with its kind, its translations and the name the owner knows the content by.
 */
abstract class ContentReviewed extends AppNotification
{
    final public function __construct(
        public readonly string $contentId,
        public readonly ContentAction $outcome,
        public readonly ?string $reason,
    ) {}

    #[\Override]
    public function group(): NotificationGroup
    {
        return NotificationGroup::Listings;
    }

    #[\Override]
    public function subjectId(): string
    {
        return $this->contentId;
    }

    /**
     * @return array<string, string|null>
     */
    #[\Override]
    protected function content(): array
    {
        $kind = $this->kind();
        $translations = $this->translations();

        return [
            'type' => "{$kind}_{$this->outcome->value}",
            "{$kind}_id" => $this->contentId,
            'title' => (string) __("{$translations}.{$this->outcome->value}.title"),
            'body' => (string) __("{$translations}.{$this->outcome->value}.body", ['title' => $this->contentTitle()]),
            'reason' => $this->reason,
        ];
    }

    /** The kind in the app's terms: `property`, `provider`, ... (`property_approve`, `property_id`). */
    abstract protected function kind(): string;

    /** The translation group holding `approve`, `reject` and `take_down`, each with a title and a body. */
    abstract protected function translations(): string;

    /** The content's name as its owner wrote it, for the body. */
    abstract protected function contentTitle(): string;
}
