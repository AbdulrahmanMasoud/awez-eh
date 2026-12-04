<?php

declare(strict_types=1);

namespace App\Domains\Places\Support;

use InvalidArgumentException;

/**
 * A week of opening hours as arithmetic, pure: times of day as seconds, how long a shift lasts,
 * and whether two shifts of a week overlap. A shift that closes earlier than it opens ends on the
 * next day; one that closes when it opens lasts 24 hours (OpeningHoursCalculator reads them so).
 */
final class OpeningWeek
{
    public const int SECONDS_PER_DAY = 86_400;

    public const int DAYS_PER_WEEK = 7;

    private const int SECONDS_PER_HOUR = 3600;

    private const int SECONDS_PER_MINUTE = 60;

    private const int SECONDS_PER_WEEK = self::SECONDS_PER_DAY * self::DAYS_PER_WEEK;

    public static function secondOfDay(string $time): int
    {
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?\z/', $time, $parts) !== 1) {
            throw new InvalidArgumentException("[{$time}] is not a time of day (HH:MM or HH:MM:SS).");
        }

        return (int) $parts[1] * self::SECONDS_PER_HOUR + (int) $parts[2] * self::SECONDS_PER_MINUTE + (int) ($parts[3] ?? 0);
    }

    /**
     * How long a shift lasts: to its closing time today, or tomorrow when that is not later than
     * its opening time.
     */
    public static function lengthInSeconds(string $opensAt, string $closesAt): int
    {
        $opens = self::secondOfDay($opensAt);
        $closes = self::secondOfDay($closesAt);

        return $closes > $opens ? $closes - $opens : self::SECONDS_PER_DAY - $opens + $closes;
    }

    /**
     * Whether any two shifts share a moment of the week, Saturday night into Sunday included.
     * Shifts that only touch (one closes when the next opens) do not overlap.
     *
     * @param  list<array{weekday: int, opens_at: string, closes_at: string}>  $shifts
     */
    public static function hasOverlap(array $shifts): bool
    {
        $intervals = [];

        foreach ($shifts as $shift) {
            $start = $shift['weekday'] * self::SECONDS_PER_DAY + self::secondOfDay($shift['opens_at']);
            $intervals[] = [$start, $start + self::lengthInSeconds($shift['opens_at'], $shift['closes_at'])];
        }

        usort($intervals, fn (array $one, array $other): int => $one[0] <=> $other[0]);

        foreach ($intervals as $index => [$start, $end]) {
            $next = $intervals[$index + 1] ?? null;

            if ($next !== null && $next[0] < $end) {
                return true;
            }
        }

        if (count($intervals) < 2) {
            return false;
        }

        // The week is a circle: the last shift may run past Saturday midnight into the first.
        return $intervals[count($intervals) - 1][1] - self::SECONDS_PER_WEEK > $intervals[0][0];
    }
}
