<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Actions;

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingEventKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Identity\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * Adds a step to a booking's timeline (`booking_events`, append-only): a change of status, or a
 * new time. The Actions that change a booking call it in the same transaction.
 */
final readonly class RecordBookingEvent
{
    public function handle(Booking $booking, BookingEventKind $kind, ?BookingStatus $from, BookingStatus $to, BookingActor $role, ?User $actor, ?string $note = null, ?CarbonInterface $oldTime = null, ?CarbonInterface $newTime = null): BookingEvent
    {
        $event = new BookingEvent(['from_status' => $from, 'to_status' => $to, 'note' => $note]);
        $event->forceFill([
            'booking_id' => $booking->id,
            'kind' => $kind,
            'actor_role' => $role,
            // The system has no account.
            'actor_id' => $role === BookingActor::System ? null : $actor?->id,
            'old_scheduled_at' => $oldTime,
            'new_scheduled_at' => $newTime,
            'created_at' => Date::now(),
        ])->save();

        return $event;
    }

    public function status(Booking $booking, ?BookingStatus $from, BookingStatus $to, BookingActor $role, ?User $actor, ?string $note = null): BookingEvent
    {
        return $this->handle($booking, BookingEventKind::Status, $from, $to, $role, $actor, $note);
    }
}
