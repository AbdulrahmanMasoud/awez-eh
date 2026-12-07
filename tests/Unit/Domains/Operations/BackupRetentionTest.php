<?php

declare(strict_types=1);

use App\Domains\Operations\Support\BackupFiles;
use App\Domains\Operations\Support\BackupRetention;
use Carbon\CarbonImmutable;

/**
 * @param  list<string>  $times
 * @return array<string, CarbonImmutable>
 */
function backupsTakenAt(array $times): array
{
    $backups = [];

    foreach ($times as $time) {
        $takenAt = CarbonImmutable::parse($time, 'UTC');
        $backups[BackupFiles::name($takenAt)] = $takenAt;
    }

    return $backups;
}

it('keeps one backup a day for the last days and one a week for the last weeks', function (): void {
    // 30 nightly backups, 1 to 30 November 2026, at 01:15 UTC (03:15 in Cairo).
    $backups = backupsTakenAt(array_map(fn (int $day): string => sprintf('2026-11-%02d 01:15:00', $day), range(1, 30)));

    $expired = new BackupRetention(daily: 14, weekly: 8, timezone: 'Africa/Cairo')->expired($backups);
    $kept = array_values(array_diff(array_keys($backups), $expired));

    // The last 14 days (17 to 30), and the newest of each earlier week: Sundays 1, 8 and 15.
    expect($kept)->toBe([
        '20261101-011500', '20261108-011500', '20261115-011500',
        ...array_map(fn (int $day): string => sprintf('202611%02d-011500', $day), range(17, 30)),
    ])->and($expired)->toHaveCount(13)
        ->and($expired[0])->toBe('20261102-011500');
});

it('keeps the newest backup of a day that has several', function (): void {
    $backups = backupsTakenAt(['2026-12-08 01:15:00', '2026-12-08 09:00:00', '2026-12-08 15:30:00', '2026-12-07 01:15:00']);

    expect(new BackupRetention(1, 0, 'Africa/Cairo')->expired($backups))
        ->toBe(['20261207-011500', '20261208-011500', '20261208-090000']);
});

it('counts a day in the given timezone, not in UTC', function (): void {
    // 22:30 UTC on the 7th is 00:30 on the 8th in Cairo: the same Cairo day as 20:00 UTC on the 8th.
    $backups = backupsTakenAt(['2026-12-07 22:30:00', '2026-12-08 20:00:00']);

    expect(new BackupRetention(5, 0, 'Africa/Cairo')->expired($backups))->toBe(['20261207-223000'])
        ->and(new BackupRetention(5, 0, 'UTC')->expired($backups))->toBe([]);
});

it('counts days among the backups that exist, so a gap deletes nothing more', function (): void {
    $backups = backupsTakenAt(['2026-06-01 01:15:00', '2026-06-02 01:15:00', '2026-12-08 01:15:00']);

    expect(new BackupRetention(3, 0, 'Africa/Cairo')->expired($backups))->toBe([])
        ->and(new BackupRetention(2, 0, 'Africa/Cairo')->expired($backups))->toBe(['20260601-011500']);
});

it('keeps a week across the new year together', function (): void {
    // Monday 28 December 2026 to Friday 1 January 2027: one ISO week (2026-W53).
    $backups = backupsTakenAt(['2026-12-28 01:15:00', '2026-12-30 01:15:00', '2027-01-01 01:15:00']);

    expect(new BackupRetention(0, 4, 'Africa/Cairo')->expired($backups))->toBe(['20261228-011500', '20261230-011500']);
});

it('keeps nothing when told to keep nothing, and has nothing to delete among none', function (): void {
    $backups = backupsTakenAt(['2026-12-07 01:15:00', '2026-12-08 01:15:00']);

    expect(new BackupRetention(0, 0, 'Africa/Cairo')->expired($backups))->toBe(['20261207-011500', '20261208-011500'])
        ->and(new BackupRetention(14, 8, 'Africa/Cairo')->expired([]))->toBe([]);
});

it('names a backup by the UTC time it was taken and finds backups by their manifests', function (): void {
    $takenAt = CarbonImmutable::parse('2026-12-08 03:15:07', 'Africa/Cairo');
    $name = BackupFiles::name($takenAt);

    expect($name)->toBe('20261208-011507')
        ->and(BackupFiles::dump($name))->toBe('database/20261208-011507.dump')
        ->and(BackupFiles::manifest($name))->toBe('database/20261208-011507.json');

    $found = BackupFiles::among([
        'database/20261208-011507.dump',
        'database/20261208-011507.json',
        // A dump whose manifest never arrived is not a backup.
        'database/20261207-011500.dump',
        'database/notes.json',
        'database/work/20261206-011500.json',
        'other/20261205-011500.json',
    ]);

    expect(array_keys($found))->toBe(['20261208-011507'])
        ->and($found['20261208-011507']->equalTo($takenAt))->toBeTrue();
});
