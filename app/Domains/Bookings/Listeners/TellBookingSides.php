<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Listeners;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingNews;
use App\Domains\Bookings\Events\BookingMoved;
use App\Domains\Bookings\Events\BookingRequested;
use App\Domains\Bookings\Events\BookingRescheduled;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Notifications\BookingUpdated;
use App\Domains\Identity\Models\User;

/**
 * Whoever did not make the change hears of it: the resident's moves go to the other side, the
 * other side's and the platform's go to the resident, and the system's go to both.
 *
 * A brokered viewing has no other side to tell: the sales team reads it in the panel.
 */
final class TellBookingSides
{
    public function requested(BookingRequested $event): void
    {
        $this->tell($event->bookingId, BookingActor::Resident, BookingNews::Requested);
    }

    public function moved(BookingMoved $event): void
    {
        $news = BookingNews::ofMove($event->to, $event->actor);

        if ($news instanceof BookingNews) {
            $this->tell($event->bookingId, $event->actor, $news);
        }
    }

    public function rescheduled(BookingRescheduled $event): void
    {
        $this->tell($event->bookingId, $event->actor, BookingNews::Rescheduled);
    }

    private function tell(string $bookingId, BookingActor $actor, BookingNews $news): void
    {
        $booking = Booking::query()->with(['resident', 'counterpart'])->find($bookingId);

        if (! $booking instanceof Booking) {
            return;
        }

        if ($news === BookingNews::Unanswered && $booking->isUnassignedUrgent()) {
            $news = BookingNews::UrgentUnanswered;
        }

        $sides = match ($actor) {
            BookingActor::Resident => [$booking->counterpart],
            BookingActor::Counterpart, BookingActor::Platform => [$booking->resident],
            BookingActor::System => [$booking->resident, $booking->counterpart],
        };

        foreach ($sides as $side) {
            if ($side instanceof User) {
                $side->notify(new BookingUpdated($bookingId, $news));
            }
        }
    }
}
