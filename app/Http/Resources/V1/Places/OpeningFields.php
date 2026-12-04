<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Places;

use App\Domains\Places\Models\OpeningHour;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Support\OpeningHoursCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;

/**
 * Whether a place is open at the moment and its next change, as the app shows them: "يقفل 11:00 م"
 * or "يفتح بكرة 9:00 ص". The moments are UTC; the label is the city's wall-clock time, in the
 * request's language, since opening hours are Cairo times (DECISIONS 40). A place with no hours
 * entered is neither open nor closed: `is_open` is null.
 */
final class OpeningFields
{
    private const int HOURS_PER_DAY = 24;

    /**
     * @return array{is_open: bool|null, always_open: bool, open_until: string|null, opens_at_next: string|null, label: string|null}
     */
    public static function of(Place $place, CarbonImmutable $now): array
    {
        if ($place->openingHours->isEmpty()) {
            return ['is_open' => null, 'always_open' => false, 'open_until' => null, 'opens_at_next' => null, 'label' => null];
        }

        $zone = Config::string('awez.display_timezone');
        $state = new OpeningHoursCalculator($zone)->stateAt($place->openingHours, $now);
        $change = $state->changesAt;

        return [
            'is_open' => $state->open,
            'always_open' => $state->alwaysOpen(),
            'open_until' => $state->open ? $change?->toIso8601ZuluString() : null,
            'opens_at_next' => $state->open ? null : $change?->toIso8601ZuluString(),
            'label' => self::label($state->open, $change?->setTimezone($zone), $now->setTimezone($zone)),
        ];
    }

    /**
     * The week as the owner entered it, Sunday first.
     *
     * @return list<array{weekday: int, opens_at: string, closes_at: string}>
     */
    public static function week(Place $place): array
    {
        return array_values($place->openingHours->map(fn (OpeningHour $hour): array => [
            'weekday' => $hour->weekday,
            'opens_at' => self::minutes($hour->opens_at),
            'closes_at' => self::minutes($hour->closes_at),
        ])->all());
    }

    private static function label(bool $open, ?CarbonImmutable $change, CarbonImmutable $now): string
    {
        if (! $change instanceof CarbonImmutable) {
            return (string) __($open ? 'places.opening.always' : 'places.opening.closed');
        }

        $time = $change->format('g:i').' '.__($change->hour < 12 ? 'places.opening.am' : 'places.opening.pm');
        $day = (string) __("places.weekdays.{$change->dayOfWeek}");

        if ($open) {
            return (string) __($change->diffInHours($now, true) < self::HOURS_PER_DAY ? 'places.opening.closes_at' : 'places.opening.closes_on', ['time' => $time, 'day' => $day]);
        }

        return (string) __(match (true) {
            $change->isSameDay($now) => 'places.opening.opens_at',
            $change->isSameDay($now->addDay()) => 'places.opening.opens_tomorrow_at',
            default => 'places.opening.opens_on',
        }, ['time' => $time, 'day' => $day]);
    }

    /** `09:00:00` as the database gives a time, to `09:00`. */
    private static function minutes(string $time): string
    {
        return substr($time, 0, 5);
    }
}
