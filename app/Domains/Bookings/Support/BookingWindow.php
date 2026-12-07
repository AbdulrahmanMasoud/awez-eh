<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Support;

use Carbon\CarbonImmutable;

/**
 * When a booking may be for: later than now, no further ahead than the settings allow, and
 * inside the hours of the day the settings name, read on the city's clock. Pure.
 */
final readonly class BookingWindow
{
    public const string PAST = 'past';

    public const string TOO_FAR = 'too_far';

    public const string OUTSIDE_HOURS = 'outside_hours';

    public function __construct(
        public int $startsAtHour,
        public int $endsAtHour,
        public int $aheadDays,
        public string $timezone,
    ) {}

    /**
     * Why a time cannot be booked, or null when it can.
     *
     * @return self::PAST|self::TOO_FAR|self::OUTSIDE_HOURS|null
     */
    public function problemWith(CarbonImmutable $at, CarbonImmutable $now): ?string
    {
        if ($at->lessThanOrEqualTo($now)) {
            return self::PAST;
        }

        if ($at->greaterThan($now->addDays($this->aheadDays))) {
            return self::TOO_FAR;
        }

        $local = $at->setTimezone($this->timezone);

        if ($local->hour < $this->startsAtHour || $local->hour > $this->endsAtHour) {
            return self::OUTSIDE_HOURS;
        }

        // The last booking of the day starts at the closing hour exactly.
        return $local->hour === $this->endsAtHour && $local->minute > 0
            ? self::OUTSIDE_HOURS
            : null;
    }
}
