<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;

/**
 * Tells a craftsman a resident reviewed a visit (`review_received`), in their own language. It
 * carries the stars, never the reviewer.
 */
final class ReviewReceived extends AppNotification
{
    public function __construct(
        public readonly string $reviewId,
        public readonly string $providerId,
        public readonly int $rating,
    ) {}

    #[\Override]
    public function group(): NotificationGroup
    {
        return NotificationGroup::Reviews;
    }

    #[\Override]
    public function subjectId(): string
    {
        return $this->reviewId;
    }

    #[\Override]
    public function route(): string
    {
        return "/providers/{$this->providerId}/reviews";
    }

    /**
     * @return array<string, string|null>
     */
    #[\Override]
    protected function content(): array
    {
        return [
            'type' => 'review_received',
            'review_id' => $this->reviewId,
            'provider_id' => $this->providerId,
            'title' => (string) __('reviews.notifications.received.title'),
            'body' => (string) __('reviews.notifications.received.body', ['rating' => (string) $this->rating]),
        ];
    }
}
