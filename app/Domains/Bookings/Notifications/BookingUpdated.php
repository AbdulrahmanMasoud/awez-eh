<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Notifications;

use App\Domains\Bookings\Enums\BookingNews;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Notifications\AppNotification;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;

/**
 * Tells a side of a booking what happened to it (`booking_confirmed`, `booking_rescheduled`,
 * ...), in their own language.
 *
 * It names what was booked by its public name only: the property's title or the craftsman's
 * name. Never a person: for a property the platform brokers, nothing here can lead to the owner
 * (invariant 2).
 */
final class BookingUpdated extends AppNotification
{
    public function __construct(public readonly string $bookingId, public readonly BookingNews $news) {}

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
        // Nobody took the urgent request: the app opens "what do you want" to write one.
        return $this->news === BookingNews::UrgentUnanswered ? '/requests/new' : "/bookings/{$this->bookingId}";
    }

    /**
     * @return array<string, string|null>
     */
    #[\Override]
    protected function content(): array
    {
        return [
            'type' => "booking_{$this->news->value}",
            'booking_id' => $this->bookingId,
            'title' => (string) __("bookings.notifications.{$this->news->value}.title"),
            'body' => (string) __("bookings.notifications.{$this->news->value}.body", ['subject' => $this->subject()]),
        ];
    }

    private function subject(): string
    {
        $booked = Booking::query()->with('bookable')->find($this->bookingId)?->bookable;

        return match (true) {
            $booked instanceof Property => $booked->title,
            $booked instanceof Provider => $booked->display_name,
            default => '',
        };
    }
}
