<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingEventKind;
use App\Domains\Bookings\Events\BookingRescheduled;
use App\Domains\Bookings\Exceptions\BookingMoveNotAllowed;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Settings\BookingsSettings;
use App\Domains\Bookings\Support\BookingMoves;
use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A new time for a booking that is asked for or confirmed, by either party (or the platform, for
 * the viewings it runs), with a reason. It is not a status (DECISIONS 60): the timeline gets a
 * step of its own with the old and the new time.
 *
 * - The resident moves a confirmed booking: it goes back to `requested`, and the other side
 *   accepts the new time or declines.
 * - The counterpart or the platform moves it: it stays as it is; the resident may cancel.
 *
 * The new time passes the same window as a new booking's.
 */
final readonly class RescheduleBooking
{
    public function __construct(
        private BookingMoves $moves,
        private BookingsSettings $settings,
        private OpenBooking $openBooking,
        private RecordBookingEvent $recordBookingEvent,
    ) {}

    public function handle(Booking $booking, BookingActor $actor, ?User $by, CarbonImmutable $at, string $reason): Booking
    {
        $this->openBooking->checkTime($at, $this->settings);

        return DB::transaction(function () use ($booking, $actor, $by, $at, $reason): Booking {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $from = $booking->status;

            // An urgent request is for now: it has no time to move until a craftsman is chosen.
            if ($booking->isUnassignedUrgent() || ! $this->moves->mayReschedule($actor, $from) || $booking->scheduled_at->equalTo($at)) {
                throw new BookingMoveNotAllowed;
            }

            $old = $booking->scheduled_at;
            $to = $this->moves->statusAfterReschedule($actor, $from);

            $booking->forceFill(['scheduled_at' => $at, 'status' => $to, 'outcome_due_at' => null])->save();
            $this->recordBookingEvent->handle($booking, BookingEventKind::Rescheduled, $from, $to, $actor, $by, trim($reason), $old, $at);

            BookingRescheduled::dispatch($booking->id, $actor);

            return $booking;
        });
    }
}
