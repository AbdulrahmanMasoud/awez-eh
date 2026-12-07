<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Exceptions\BookingMoveNotAllowed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Settings\BookingsSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * The system declines what nobody answered: a booking still `requested` so many hours after it
 * was asked for (or sent back to be accepted again), or so close to its time, as the settings
 * say. Each goes through MoveBooking, so the timeline says the system did it and the resident is
 * told once: running it again finds nothing left (invariant 7).
 */
final readonly class DeclineUnansweredBookings
{
    public function __construct(
        private MoveBooking $moveBooking,
        private BookingsSettings $settings,
    ) {}

    /**
     * @return int How many were declined now.
     */
    public function handle(): int
    {
        $now = Date::now();
        $askedBefore = $now->copy()->subHours($this->settings->decline_unanswered_after_hours);
        $startsBefore = $now->copy()->addMinutes($this->settings->decline_unanswered_before_minutes);
        $declined = 0;

        Booking::query()
            ->where('status', BookingStatus::Requested)
            // An urgent request with nobody chosen follows its own clock (DispatchUrgentBooking).
            ->whereNotNull('bookable_id')
            ->where(fn (Builder $due) => $due
                ->where('scheduled_at', '<=', $startsBefore)
                // Since when it waits: the last step that left it asked for.
                ->orWhereRaw("(select max(created_at) from booking_events where booking_events.booking_id = bookings.id and booking_events.to_status = 'requested') <= ?", [$askedBefore]))
            ->lazyById()
            ->each(function (Booking $booking) use (&$declined): void {
                try {
                    $this->moveBooking->handle($booking, BookingMove::Decline, BookingActor::System);
                    $declined++;
                } catch (BookingMoveNotAllowed) {
                    // Answered while this ran.
                }
            });

        return $declined;
    }
}
