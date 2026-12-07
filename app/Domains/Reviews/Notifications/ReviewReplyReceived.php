<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Notifications;

use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;

/**
 * Tells a resident the craftsman answered their review (`review_answered`), in their own
 * language. It opens the booking, which shows the review and its answer.
 */
final class ReviewReplyReceived extends AppNotification
{
    public function __construct(
        public readonly string $reviewId,
        public readonly string $bookingId,
        public readonly string $providerName,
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
        return "/bookings/{$this->bookingId}";
    }

    /**
     * @return array<string, string|null>
     */
    #[\Override]
    protected function content(): array
    {
        return [
            'type' => 'review_answered',
            'review_id' => $this->reviewId,
            'booking_id' => $this->bookingId,
            'title' => (string) __('reviews.notifications.answered.title'),
            'body' => (string) __('reviews.notifications.answered.body', ['name' => $this->providerName]),
        ];
    }
}
