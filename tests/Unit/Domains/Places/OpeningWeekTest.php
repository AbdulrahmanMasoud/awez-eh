<?php

declare(strict_types=1);

use App\Domains\Places\Support\OpeningWeek;

/**
 * @param  list<array{int, string, string}>  $rows
 */
function weekOverlaps(array $rows): bool
{
    return OpeningWeek::hasOverlap(array_map(
        fn (array $row): array => ['weekday' => $row[0], 'opens_at' => $row[1], 'closes_at' => $row[2]],
        $rows,
    ));
}

it('accepts a week whose shifts never meet', function (array $rows): void {
    expect(weekOverlaps($rows))->toBeFalse();
})->with([
    'no hours at all' => [[]],
    'one shift' => [[[0, '09:00', '17:00']]],
    'split shifts with a break' => [[[0, '10:00', '15:00'], [0, '17:00', '23:00']]],
    'shifts that touch' => [[[0, '10:00', '15:00'], [0, '15:00', '23:00']]],
    'given out of order' => [[[0, '17:00', '23:00'], [0, '10:00', '15:00']]],
    'past midnight, then the next afternoon' => [[[5, '18:00', '02:00'], [6, '12:00', '02:00']]],
    'past midnight until the next opening exactly' => [[[5, '18:00', '09:00'], [6, '09:00', '12:00']]],
    'Saturday night into Sunday morning' => [[[6, '20:00', '02:00'], [0, '02:00', '10:00']]],
    'every day for 24 hours' => [array_map(fn (int $day): array => [$day, '00:00', '00:00'], range(0, 6))],
    'times with seconds' => [[[0, '09:00:00', '17:00:00'], [0, '17:00:00', '20:00:00']]],
]);

it('refuses shifts that overlap', function (array $rows): void {
    expect(weekOverlaps($rows))->toBeTrue();
})->with([
    'on one day' => [[[0, '09:00', '17:00'], [0, '16:59', '20:00']]],
    'one inside another' => [[[0, '09:00', '17:00'], [0, '10:00', '11:00']]],
    'the same shift twice' => [[[0, '09:00', '17:00'], [0, '09:00', '17:00']]],
    'past midnight into the next morning shift' => [[[5, '18:00', '02:00'], [6, '01:00', '10:00']]],
    'Saturday night into Sunday morning' => [[[0, '01:00', '10:00'], [6, '20:00', '02:00']]],
    'a 24-hour day beside a shift on it' => [[[2, '00:00', '00:00'], [2, '10:00', '12:00']]],
    'a 24-hour shift from 09:00 into the next morning' => [[[2, '09:00', '09:00'], [3, '08:00', '12:00']]],
]);

it('reads a time of day as seconds, and refuses what is not one', function (): void {
    expect(OpeningWeek::secondOfDay('09:30'))->toBe(34_200)
        ->and(OpeningWeek::secondOfDay('23:59:59'))->toBe(86_399)
        ->and(OpeningWeek::lengthInSeconds('18:00', '02:00'))->toBe(28_800)
        ->and(OpeningWeek::lengthInSeconds('09:00', '09:00'))->toBe(86_400)
        ->and(OpeningWeek::lengthInSeconds('09:00', '17:00'))->toBe(28_800);

    expect(fn (): int => OpeningWeek::secondOfDay('25:00'))->toThrow(InvalidArgumentException::class);
});
