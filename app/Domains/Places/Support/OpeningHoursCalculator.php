<?php

declare(strict_types=1);

namespace App\Domains\Places\Support;

use App\Domains\Places\Models\OpeningHour;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Whether a place is open at a moment. Pure: it reads opening hours already loaded and does no I/O.
 *
 * Hours are wall-clock times in the city's zone, so the moment is read in that zone first, with
 * its summer time. An interval is open from its opening time up to, not including, its closing
 * time; one that closes earlier than it opens ends on the next day, and one that closes when it
 * opens lasts 24 hours.
 */
final readonly class OpeningHoursCalculator
{
    private const int SECONDS_PER_DAY = 86_400;

    public const int DAYS_PER_WEEK = 7;

    public function __construct(private string $timezone) {}

    /**
     * @param  iterable<OpeningHour>  $hours
     */
    public function isOpenAt(iterable $hours, CarbonImmutable $moment): bool
    {
        $local = $moment->setTimezone($this->timezone);
        $weekday = $local->dayOfWeek;
        // Wall-clock seconds, not seconds elapsed since midnight: they differ on the two days a
        // year the clocks change, and Egypt changes them at midnight.
        $second = $local->hour * 3600 + $local->minute * 60 + $local->second;

        foreach ($hours as $hour) {
            if ($this->covers($hour, $weekday, $second)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the place is open at the moment, and when that changes next. Shifts that touch or
     * overlap count as one: a place open until midnight and from midnight closes when the second
     * shift ends. A place open through the whole week ahead never closes.
     *
     * @param  iterable<OpeningHour>  $hours
     */
    public function stateAt(iterable $hours, CarbonImmutable $moment): OpeningState
    {
        $local = $moment->setTimezone($this->timezone);
        $now = $local->hour * 3600 + $local->minute * 60 + $local->second;
        $intervals = $this->joined($this->intervalsAround($hours, $local->dayOfWeek));

        foreach ($intervals as [$start, $end]) {
            if ($start <= $now && $now < $end) {
                $neverCloses = $end - $now >= self::DAYS_PER_WEEK * self::SECONDS_PER_DAY;

                return new OpeningState(true, $neverCloses ? null : $this->wallClock($local, $end));
            }

            if ($start > $now) {
                return new OpeningState(false, $this->wallClock($local, $start));
            }
        }

        return new OpeningState(false, null);
    }

    /**
     * Every shift from yesterday (one that crossed midnight may still be open) to past a week
     * ahead, as wall-clock seconds counted from the start of today.
     *
     * @param  iterable<OpeningHour>  $hours
     * @return list<array{int, int}>
     */
    private function intervalsAround(iterable $hours, int $today): array
    {
        $intervals = [];

        foreach ($hours as $hour) {
            for ($day = -1; $day <= self::DAYS_PER_WEEK + 1; $day++) {
                if ($hour->weekday !== (($today + $day) % self::DAYS_PER_WEEK + self::DAYS_PER_WEEK) % self::DAYS_PER_WEEK) {
                    continue;
                }

                $start = $day * self::SECONDS_PER_DAY + OpeningWeek::secondOfDay($hour->opens_at);
                $intervals[] = [$start, $start + OpeningWeek::lengthInSeconds($hour->opens_at, $hour->closes_at)];
            }
        }

        usort($intervals, fn (array $one, array $other): int => $one[0] <=> $other[0]);

        return $intervals;
    }

    /**
     * @param  list<array{int, int}>  $intervals  Ordered by their start.
     * @return list<array{int, int}>
     */
    private function joined(array $intervals): array
    {
        $joined = [];

        foreach ($intervals as [$start, $end]) {
            $last = count($joined) - 1;

            if ($last >= 0 && $start <= $joined[$last][1]) {
                $joined[$last][1] = max($joined[$last][1], $end);

                continue;
            }

            $joined[] = [$start, $end];
        }

        return $joined;
    }

    /**
     * The moment the city's clocks show a wall-clock second counted from the start of today.
     */
    private function wallClock(CarbonImmutable $local, int $second): CarbonImmutable
    {
        $days = intdiv($second, self::SECONDS_PER_DAY) - ($second % self::SECONDS_PER_DAY < 0 ? 1 : 0);
        $ofDay = $second - $days * self::SECONDS_PER_DAY;

        return $local->startOfDay()
            ->addDays($days)
            ->setTime(intdiv($ofDay, 3600), intdiv($ofDay % 3600, 60), $ofDay % 60)
            ->utc();
    }

    private function covers(OpeningHour $hour, int $weekday, int $second): bool
    {
        $opens = $this->secondOfDay($hour->opens_at);
        $closes = $this->secondOfDay($hour->closes_at);

        if ($opens < $closes) {
            return $hour->weekday === $weekday && $second >= $opens && $second < $closes;
        }

        // From the opening time to the end of the day, then from midnight to the closing time.
        $nextDay = ($hour->weekday + 1) % self::DAYS_PER_WEEK;

        return ($hour->weekday === $weekday && $second >= $opens)
            || ($nextDay === $weekday && $second < $closes);
    }

    private function secondOfDay(string $time): int
    {
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?\z/', $time, $parts) !== 1) {
            throw new InvalidArgumentException("[{$time}] is not a time of day (HH:MM or HH:MM:SS).");
        }

        $second = (int) $parts[1] * 3600 + (int) $parts[2] * 60 + (int) ($parts[3] ?? 0);

        return $second % self::SECONDS_PER_DAY;
    }
}
