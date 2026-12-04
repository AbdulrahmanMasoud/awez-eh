<?php

declare(strict_types=1);

use App\Domains\Places\Models\OpeningHour;
use App\Domains\Places\Support\OpeningHoursCalculator;
use App\Domains\Places\Support\OpeningState;
use Carbon\CarbonImmutable;

/**
 * @param  list<array{int, string, string}>  $rows
 */
function stateAt(array $rows, string $cairoTime): OpeningState
{
    $hours = array_map(
        fn (array $row): OpeningHour => new OpeningHour(['weekday' => $row[0], 'opens_at' => $row[1], 'closes_at' => $row[2]]),
        $rows,
    );

    return new OpeningHoursCalculator('Africa/Cairo')->stateAt($hours, CarbonImmutable::parse($cairoTime, 'Africa/Cairo')->utc());
}

function inCairo(?CarbonImmutable $moment): ?string
{
    return $moment?->setTimezone('Africa/Cairo')->format('Y-m-d H:i:s');
}

// 2026-11-29 is a Sunday (0), 2026-12-04 a Friday (5) and 2026-12-05 a Saturday (6).

it('says when an open place closes', function (): void {
    $state = stateAt([[0, '09:00', '23:00']], '2026-11-29 12:00:00');

    expect($state->open)->toBeTrue()
        ->and(inCairo($state->changesAt))->toBe('2026-11-29 23:00:00')
        ->and($state->changesAt?->getTimezone()->getName())->toBe('UTC');
});

it('says when a closed place opens next: later today, tomorrow, or days ahead', function (string $time, string $opens): void {
    $state = stateAt([[0, '09:00', '15:00'], [0, '17:00', '23:00'], [1, '10:00', '14:00'], [4, '08:00', '12:00']], $time);

    expect($state->open)->toBeFalse()->and(inCairo($state->changesAt))->toBe($opens);
})->with([
    'before the first shift' => ['2026-11-29 07:00:00', '2026-11-29 09:00:00'],
    'in the midday break' => ['2026-11-29 15:00:00', '2026-11-29 17:00:00'],
    'after closing, tomorrow' => ['2026-11-29 23:00:00', '2026-11-30 10:00:00'],
    'days ahead' => ['2026-11-30 14:00:00', '2026-12-03 08:00:00'],
    'the same weekday next week' => ['2026-12-03 12:00:00', '2026-12-06 09:00:00'],
]);

it('closes after midnight for a shift that crosses it, seen from either day', function (string $time): void {
    $state = stateAt([[5, '18:00', '02:00']], $time);

    expect($state->open)->toBeTrue()->and(inCairo($state->changesAt))->toBe('2026-12-05 02:00:00');
})->with(['Friday night' => ['2026-12-04 23:30:00'], 'Saturday after midnight' => ['2026-12-05 01:59:59']]);

it('joins shifts that touch: the place closes when the last of them ends', function (): void {
    // Friday 20:00 to midnight, then Saturday from midnight to 03:00.
    $state = stateAt([[5, '20:00', '00:00'], [6, '00:00', '03:00']], '2026-12-04 21:00:00');

    expect($state->open)->toBeTrue()->and(inCairo($state->changesAt))->toBe('2026-12-05 03:00:00');
});

it('never closes when every day is open for 24 hours', function (): void {
    $state = stateAt(array_map(fn (int $day): array => [$day, '00:00', '00:00'], range(0, 6)), '2026-12-04 13:00:00');

    expect($state->open)->toBeTrue()->and($state->changesAt)->toBeNull()->and($state->alwaysOpen())->toBeTrue();
});

it('closes at the end of a single 24-hour day', function (): void {
    $state = stateAt([[5, '09:00', '09:00']], '2026-12-04 13:00:00');

    expect($state->open)->toBeTrue()
        ->and(inCairo($state->changesAt))->toBe('2026-12-05 09:00:00')
        ->and($state->alwaysOpen())->toBeFalse();
});

it('has no next opening without hours', function (): void {
    $state = stateAt([], '2026-12-04 13:00:00');

    expect($state->open)->toBeFalse()->and($state->changesAt)->toBeNull()->and($state->alwaysOpen())->toBeFalse();
});

it('agrees with isOpenAt at the edges of an interval', function (string $time, bool $open): void {
    expect(stateAt([[0, '09:00', '17:00']], $time)->open)->toBe($open);
})->with([
    'the second before opening' => ['2026-11-29 08:59:59', false],
    'at opening' => ['2026-11-29 09:00:00', true],
    'the last second' => ['2026-11-29 16:59:59', true],
    'at closing' => ['2026-11-29 17:00:00', false],
]);

it('gives wall-clock times across a daylight-saving change', function (): void {
    // Egypt's clocks go forward at midnight on Friday 2026-04-24: the day is 23 hours long.
    $before = stateAt([[5, '09:00', '22:00']], '2026-04-23 20:00:00');
    $after = stateAt([[5, '09:00', '22:00']], '2026-04-24 10:00:00');

    expect(inCairo($before->changesAt))->toBe('2026-04-24 09:00:00')
        ->and(inCairo($after->changesAt))->toBe('2026-04-24 22:00:00');
});
