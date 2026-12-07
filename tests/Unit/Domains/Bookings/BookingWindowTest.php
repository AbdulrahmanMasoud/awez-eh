<?php

declare(strict_types=1);

use App\Domains\Bookings\Support\BookingWindow;
use Carbon\CarbonImmutable;

mutates(BookingWindow::class);

beforeEach(function (): void {
    // 9:00 to 21:00 on Cairo's clock (UTC+2 in December), up to 30 days ahead.
    $this->window = new BookingWindow(9, 21, 30, 'Africa/Cairo');
    $this->now = CarbonImmutable::parse('2026-12-08 10:00:00', 'UTC');
});

it('says why a time cannot be booked, or nothing when it can', function (string $at, ?string $problem): void {
    expect($this->window->problemWith(CarbonImmutable::parse($at, 'UTC'), $this->now))->toBe($problem);
})->with([
    'now itself' => ['2026-12-08 10:00:00', 'past'],
    'a second ago' => ['2026-12-08 09:59:59', 'past'],
    'a second from now' => ['2026-12-08 10:00:01', null],
    'opening, 9:00 in Cairo' => ['2026-12-09 07:00:00', null],
    'a minute before opening' => ['2026-12-09 06:59:00', 'outside_hours'],
    'closing, 21:00 in Cairo' => ['2026-12-09 19:00:00', null],
    'a minute after closing' => ['2026-12-09 19:01:00', 'outside_hours'],
    'an hour after closing, on the hour' => ['2026-12-09 20:00:00', 'outside_hours'],
    'the last minute before closing' => ['2026-12-09 18:59:00', null],
    'midnight in Cairo' => ['2026-12-09 22:00:00', 'outside_hours'],
    // 13:00 UTC is 15:00 in Cairo: read on the city's clock, not the server's.
    'the afternoon' => ['2026-12-20 13:00:00', null],
    'thirty days ahead to the second' => ['2027-01-07 10:00:00', null],
    'a second past thirty days' => ['2027-01-07 10:00:01', 'too_far'],
    'far ahead and at night: too far first' => ['2027-03-01 23:00:00', 'too_far'],
]);

it('reads the hours on the clock of the zone it is given', function (): void {
    $utc = new BookingWindow(9, 21, 30, 'UTC');

    // 07:00 UTC is 9:00 in Cairo but 7:00 in UTC.
    expect($utc->problemWith(CarbonImmutable::parse('2026-12-09 07:00:00', 'UTC'), $this->now))->toBe('outside_hours')
        ->and($utc->problemWith(CarbonImmutable::parse('2026-12-09 09:00:00', 'UTC'), $this->now))->toBeNull()
        ->and($utc->problemWith(CarbonImmutable::parse('2026-12-09 21:00:00', 'UTC'), $this->now))->toBeNull()
        ->and($utc->problemWith(CarbonImmutable::parse('2026-12-09 21:01:00', 'UTC'), $this->now))->toBe('outside_hours');
});

it('counts minutes, not only hours', function (): void {
    $short = new BookingWindow(9, 10, 1, 'UTC');

    expect($short->problemWith(CarbonImmutable::parse('2026-12-08 10:00:30', 'UTC'), $this->now))->toBeNull()
        ->and($short->problemWith(CarbonImmutable::parse('2026-12-08 10:01:00', 'UTC'), $this->now))->toBe('outside_hours')
        ->and($short->problemWith(CarbonImmutable::parse('2026-12-09 08:59:00', 'UTC'), $this->now))->toBe('outside_hours')
        ->and($short->problemWith(CarbonImmutable::parse('2026-12-09 09:30:00', 'UTC'), $this->now))->toBeNull();
});
