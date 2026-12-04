<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Places\Models\OpeningHour;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Places\Support\OpeningHoursCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const SCOPE_TEST_PLACES = 120;
const SCOPE_TEST_RANDOM_MOMENTS = 400;
const SCOPE_TEST_EDGE_ROWS = 60;

function randomTimeOfDay(): string
{
    return sprintf('%02d:%02d', mt_rand(0, 23), mt_rand(0, 59));
}

/**
 * One weekday's shifts, of a random kind: closed, one shift, across midnight, split, 24 hours
 * from midnight or from any minute, and anything at all.
 *
 * @return list<array{string, string}>
 */
function randomShifts(): array
{
    $ordered = function (): array {
        $times = [randomTimeOfDay(), randomTimeOfDay(), randomTimeOfDay(), randomTimeOfDay()];
        sort($times);

        return $times;
    };

    return match (mt_rand(0, 7)) {
        0 => [],
        1 => (fn (array $t): array => $t[0] === $t[1] ? [] : [[$t[0], $t[1]]])($ordered()),
        // Closes after midnight.
        2 => (fn (array $t): array => $t[0] === $t[3] ? [] : [[$t[3], $t[0]]])($ordered()),
        // A midday break.
        3 => (fn (array $t): array => array_values(array_filter([[$t[0], $t[1]], [$t[2], $t[3]]], fn (array $shift): bool => $shift[0] !== $shift[1])))($ordered()),
        4 => [['00:00', '00:00']],
        5 => (fn (string $time): array => [[$time, $time]])(randomTimeOfDay()),
        // An afternoon shift and a night shift that runs past midnight.
        6 => (fn (array $t): array => array_values(array_filter([[$t[1], $t[2]], [$t[3], $t[0]]], fn (array $shift): bool => $shift[0] !== $shift[1])))($ordered()),
        default => [[randomTimeOfDay(), randomTimeOfDay()]],
    };
}

it('answers "open now" in SQL exactly as OpeningHoursCalculator does', function (): void {
    // Seeded: a failure names its moment and can be run again.
    mt_srand(20_261_204);
    $zone = 'Africa/Cairo';
    $city = City::factory()->create();
    $district = District::factory()->for($city)->create();
    $category = PlaceCategory::factory()->create();

    $places = Place::factory()->count(SCOPE_TEST_PLACES)->recycle($city)->recycle($district)->recycle($category)->unclaimed()->published()->create();
    $rows = [];

    foreach ($places as $place) {
        foreach (range(0, 6) as $weekday) {
            foreach (randomShifts() as [$opens, $closes]) {
                $rows[] = ['id' => (string) Str::uuid7(), 'place_id' => $place->id, 'weekday' => $weekday, 'opens_at' => $opens, 'closes_at' => $closes, 'created_at' => now(), 'updated_at' => now()];
            }
        }
    }

    foreach (array_chunk($rows, 500) as $chunk) {
        OpeningHour::query()->insert($chunk);
    }

    // Statistics, as a real table has them: the rows were inserted in this transaction.
    DB::statement('analyze opening_hours');
    DB::statement('analyze places');

    $moments = [];

    // Any minute and second of four weeks.
    $start = CarbonImmutable::parse('2026-12-01 00:00:00', $zone);
    foreach (range(1, SCOPE_TEST_RANDOM_MOMENTS) as $ignored) {
        $moments[] = $start->addSeconds(mt_rand(0, 28 * 86_400));
    }

    // The exact opening and closing minutes of real rows, and the second on each side of them.
    foreach (array_rand($rows, SCOPE_TEST_EDGE_ROWS) as $index) {
        $row = $rows[$index];
        $day = CarbonImmutable::parse('2026-12-06', $zone)->addDays($row['weekday']);

        foreach ([$row['opens_at'], $row['closes_at']] as $time) {
            foreach ([0, 1] as $dayAfter) {
                $edge = $day->addDays($dayAfter)->setTimeFromTimeString($time);
                $moments[] = $edge->subSecond();
                $moments[] = $edge;
                $moments[] = $edge->addSecond();
            }
        }
    }

    // Both sides of both daylight-saving changes of 2026 (the clocks move at midnight).
    $transitions = array_slice(new DateTimeZone($zone)->getTransitions(strtotime('2026-01-01'), strtotime('2026-12-31')), 1);
    expect($transitions)->toHaveCount(2);

    foreach ($transitions as $transition) {
        $change = CarbonImmutable::createFromTimestampUTC($transition['ts']);

        foreach ([-90_000, -7200, -3601, -3600, -1800, -1, 0, 1, 1800, 3599, 3600, 3601, 7200, 90_000] as $offset) {
            $moments[] = $change->addSeconds($offset);
        }
    }

    $calculator = new OpeningHoursCalculator($zone);
    $places->load('openingHours');
    $disagreements = [];
    $open = 0;

    foreach ($moments as $moment) {
        $moment = $moment->utc();
        $bySql = Place::query()->openNow($moment)->pluck('id')->sort()->values()->all();
        $byCalculator = $places->filter(fn (Place $place): bool => $calculator->isOpenAt($place->openingHours, $moment))->pluck('id')->sort()->values()->all();
        $open += count($bySql);

        if ($bySql !== $byCalculator) {
            $disagreements[] = $moment->toIso8601String();
        }
    }

    expect($disagreements)->toBe([])
        // The test means nothing if nearly everything is open, or closed.
        ->and($open)->toBeGreaterThan(count($moments) * SCOPE_TEST_PLACES / 10)
        ->and($open)->toBeLessThan(count($moments) * SCOPE_TEST_PLACES * 9 / 10)
        ->and(count($moments))->toBe(SCOPE_TEST_RANDOM_MOMENTS + SCOPE_TEST_EDGE_ROWS * 12 + 28);
});

it('reads the moment in Cairo time: the same instant is another weekday and hour there', function (): void {
    $place = Place::factory()->unclaimed()->published()->create();
    // Saturday 01:00 to 03:00 in Cairo is Friday 23:00 to Saturday 01:00 in UTC (winter, UTC+2).
    OpeningHour::factory()->for($place)->create(['weekday' => 6, 'opens_at' => '01:00', 'closes_at' => '03:00']);

    expect(Place::query()->openNow(CarbonImmutable::parse('2026-12-04 23:30:00', 'UTC'))->count())->toBe(1)
        ->and(Place::query()->openNow(CarbonImmutable::parse('2026-12-05 01:00:00', 'UTC'))->count())->toBe(0)
        ->and(Place::query()->openNow(CarbonImmutable::parse('2026-12-05 23:30:00', 'UTC'))->count())->toBe(0);
});

it('leaves out a place with no hours', function (): void {
    Place::factory()->unclaimed()->published()->create();

    expect(Place::query()->openNow(CarbonImmutable::now())->count())->toBe(0);
});
