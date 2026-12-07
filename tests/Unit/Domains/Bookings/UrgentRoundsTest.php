<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\UrgentStep;
use App\Domains\Bookings\Support\UrgentRounds;
use Carbon\CarbonImmutable;

mutates(UrgentRounds::class);

function urgentRounds(int $window = 180, int $rounds = 3, int $expire = 30): UrgentRounds
{
    return new UrgentRounds($window, $rounds, $expire);
}

function urgentClock(int $seconds = 0): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-13 20:00:00', 'UTC')->addSeconds($seconds);
}

it('gives a craftsman the window to answer, and not a second more', function (int $after, bool $may): void {
    expect(urgentRounds()->mayAnswer(urgentClock(), urgentClock($after)))->toBe($may);
})->with([
    'at once' => [0, true],
    'a second before the end' => [179, true],
    'at the end' => [180, false],
    'a second late' => [181, false],
]);

it('ends the window after the seconds of the settings', function (): void {
    expect(urgentRounds(window: 90)->windowEndsAt(urgentClock())->equalTo(urgentClock(90)))->toBeTrue()
        ->and(urgentRounds(window: 90)->mayAnswer(urgentClock(), urgentClock(89)))->toBeTrue()
        ->and(urgentRounds(window: 90)->mayAnswer(urgentClock(), urgentClock(90)))->toBeFalse();
});

it('closes a request the minutes of the settings after it was made', function (int $after, bool $expired): void {
    expect(urgentRounds()->expired(urgentClock(), urgentClock($after)))->toBe($expired);
})->with([
    'new' => [0, false],
    'a second before' => [1799, false],
    'on the minute' => [1800, true],
    'later' => [1801, true],
]);

it('asks the first round of a new request', function (): void {
    expect(urgentRounds()->step(0, urgentClock(), 0, false, urgentClock(), urgentClock()))->toBe(UrgentStep::AskNext);
});

it('waits while a craftsman of the round may still answer', function (): void {
    expect(urgentRounds()->step(1, urgentClock(), 1, false, urgentClock(), urgentClock(179)))->toBe(UrgentStep::Wait)
        ->and(urgentRounds()->step(3, urgentClock(), 3, false, urgentClock(), urgentClock(10)))->toBe(UrgentStep::Wait);
});

it('asks the next round once the window ended with no offer', function (): void {
    expect(urgentRounds()->step(1, urgentClock(), 3, false, urgentClock(), urgentClock(180)))->toBe(UrgentStep::AskNext)
        ->and(urgentRounds()->step(2, urgentClock(180), 2, false, urgentClock(), urgentClock(360)))->toBe(UrgentStep::AskNext);
});

it('does not wait for the window when everyone asked said no', function (): void {
    expect(urgentRounds()->step(1, urgentClock(), 0, false, urgentClock(), urgentClock(5)))->toBe(UrgentStep::AskNext);
});

it('gives up after the last round', function (int $round, UrgentStep $step): void {
    expect(urgentRounds()->step($round, urgentClock(), 0, false, urgentClock(), urgentClock(200)))->toBe($step);
})->with([
    'second of three' => [2, UrgentStep::AskNext],
    'third of three' => [3, UrgentStep::GiveUp],
    'past the last' => [4, UrgentStep::GiveUp],
]);

it('reads the number of rounds from the settings', function (): void {
    expect(urgentRounds(rounds: 1)->step(1, urgentClock(), 0, false, urgentClock(), urgentClock(200)))->toBe(UrgentStep::GiveUp)
        ->and(urgentRounds(rounds: 5)->step(4, urgentClock(), 0, false, urgentClock(), urgentClock(200)))->toBe(UrgentStep::AskNext);
});

it('holds the request for the resident once an offer is in', function (): void {
    // Whatever the round and the window, nobody else is asked.
    expect(urgentRounds()->step(1, urgentClock(), 2, true, urgentClock(), urgentClock(10)))->toBe(UrgentStep::Hold)
        ->and(urgentRounds()->step(1, urgentClock(), 0, true, urgentClock(), urgentClock(500)))->toBe(UrgentStep::Hold)
        ->and(urgentRounds()->step(3, urgentClock(), 0, true, urgentClock(), urgentClock(500)))->toBe(UrgentStep::Hold);
});

it('gives up on a request nobody was chosen for in time, offers or not', function (): void {
    expect(urgentRounds()->step(1, urgentClock(), 0, true, urgentClock(), urgentClock(1800)))->toBe(UrgentStep::GiveUp)
        ->and(urgentRounds()->step(1, urgentClock(1700), 3, false, urgentClock(), urgentClock(1800)))->toBe(UrgentStep::GiveUp)
        ->and(urgentRounds()->step(1, urgentClock(), 0, true, urgentClock(), urgentClock(1799)))->toBe(UrgentStep::Hold)
        ->and(urgentRounds(expire: 5)->step(0, urgentClock(), 0, false, urgentClock(), urgentClock(300)))->toBe(UrgentStep::GiveUp);
});
