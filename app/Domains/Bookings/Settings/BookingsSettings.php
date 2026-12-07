<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * What an admin tunes for bookings (إعدادات الحجوزات): the hours of the day a booking may be
 * for, how far ahead, how many a resident may have open, and when a booking nobody answered is
 * declined. Defaults are in database/settings.
 */
final class BookingsSettings extends Settings
{
    /** The first hour of the day a booking may be for, on Cairo's clock (9 is 09:00). */
    public int $day_starts_at_hour;

    /** The hour a booking may no longer start after (21 is 21:00 at the latest). */
    public int $day_ends_at_hour;

    /** How many days ahead a booking may be for. */
    public int $book_ahead_days;

    /** Bookings not yet over that one resident may have at once. */
    public int $open_bookings_per_resident;

    /** Bookings not yet over that one resident may have for the same property or craftsman. */
    public int $open_bookings_per_pair;

    /** A booking nobody answered is declined this many hours after it was asked for. */
    public int $decline_unanswered_after_hours;

    /** And, whatever its age, this many minutes before its time. */
    public int $decline_unanswered_before_minutes;

    public static function group(): string
    {
        return 'bookings';
    }

    /**
     * @return array{day_starts_at_hour: int, day_ends_at_hour: int, book_ahead_days: int, open_bookings_per_resident: int, open_bookings_per_pair: int, decline_unanswered_after_hours: int, decline_unanswered_before_minutes: int}
     */
    public function values(): array
    {
        return [
            'day_starts_at_hour' => $this->day_starts_at_hour,
            'day_ends_at_hour' => $this->day_ends_at_hour,
            'book_ahead_days' => $this->book_ahead_days,
            'open_bookings_per_resident' => $this->open_bookings_per_resident,
            'open_bookings_per_pair' => $this->open_bookings_per_pair,
            'decline_unanswered_after_hours' => $this->decline_unanswered_after_hours,
            'decline_unanswered_before_minutes' => $this->decline_unanswered_before_minutes,
        ];
    }
}
