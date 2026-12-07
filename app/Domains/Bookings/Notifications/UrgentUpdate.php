<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Notifications;

use App\Domains\Bookings\Enums\UrgentNews;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;

/**
 * News of an urgent request ("a craftsman in 30 minutes"), to the craftsmen asked or to the
 * resident. It names the trade and nothing of either side.
 */
final class UrgentUpdate extends AppNotification
{
    public function __construct(public readonly string $bookingId, public readonly UrgentNews $news) {}

    #[\Override]
    public function group(): NotificationGroup
    {
        return NotificationGroup::Bookings;
    }

    #[\Override]
    public function subjectId(): string
    {
        return $this->bookingId;
    }

    #[\Override]
    public function route(): string
    {
        return $this->news->route($this->bookingId);
    }

    /** A craftsman who is available hears of an urgent job even with bookings muted. */
    #[\Override]
    public function ignoresMutes(): bool
    {
        return $this->news === UrgentNews::Asked;
    }

    /**
     * @return array<string, string|null>
     */
    #[\Override]
    protected function content(): array
    {
        $trade = Booking::query()->with('trade')->find($this->bookingId)?->trade->name ?? '';

        return [
            'type' => "urgent_{$this->news->value}",
            'booking_id' => $this->bookingId,
            'title' => (string) __("bookings.urgent.notifications.{$this->news->value}.title"),
            'body' => (string) __("bookings.urgent.notifications.{$this->news->value}.body", ['trade' => $trade]),
        ];
    }
}
