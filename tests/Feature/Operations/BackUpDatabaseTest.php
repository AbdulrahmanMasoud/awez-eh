<?php

declare(strict_types=1);

use App\Domains\Operations\Actions\BackUpDatabase;
use App\Domains\Operations\Exceptions\BackupFailed;
use Carbon\CarbonImmutable;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('backups');
    $this->work = storage_path('framework/testing/backups-'.bin2hex(random_bytes(4)));
    config(['awez.backups.work_path' => $this->work, 'awez.release.revision' => '1a2b3c4']);
    CarbonImmutable::setTestNow('2026-12-08 01:15:00');

    // pg_dump itself is not run: the image's is PostgreSQL 18's, a test machine's may not be.
    // The fake writes the file pg_dump was told to write.
    $this->dumped = 'a dump of the database';
    Process::fake(function (PendingProcess $process): mixed {
        $command = (array) $process->command;
        File::put((string) $command[array_search('--file', $command, true) + 1], $this->dumped);

        return Process::result();
    });
});

afterEach(function (): void {
    File::deleteDirectory($this->work);
});

it('stores the dump and a manifest that describes it', function (): void {
    $manifest = app(BackUpDatabase::class)->handle();

    Storage::disk('backups')->assertExists(['database/20261208-011500.dump', 'database/20261208-011500.json']);

    $stored = json_decode((string) Storage::disk('backups')->get('database/20261208-011500.json'), true, flags: JSON_THROW_ON_ERROR);

    expect(Storage::disk('backups')->get('database/20261208-011500.dump'))->toBe($this->dumped)
        ->and($stored)->toMatchArray([
            'name' => '20261208-011500',
            'taken_at' => '2026-12-08T01:15:00+00:00',
            'database' => config('database.connections.pgsql.database'),
            'revision' => '1a2b3c4',
            'dump' => 'database/20261208-011500.dump',
            'size_bytes' => strlen($this->dumped),
            'sha256' => hash('sha256', $this->dumped),
        ])
        ->and($stored['tables'])->toHaveKeys(['users', 'properties', 'migrations', 'leads'])
        // PostGIS's own table comes back with the extension, not from the dump.
        ->and($stored['tables'])->not->toHaveKey('spatial_ref_sys')
        ->and($stored['tables']['migrations'])->toBeGreaterThan(50)
        ->and($manifest->rows())->toBe(array_sum($stored['tables']));

    // Nothing is left where pg_dump wrote.
    expect(File::files($this->work))->toBe([]);
});

it('runs pg_dump in an exported snapshot, with the password out of the command line', function (): void {
    app(BackUpDatabase::class)->handle();

    Process::assertRan(function (PendingProcess $process): bool {
        $command = (array) $process->command;

        return $command[0] === 'pg_dump'
            && in_array('--format=custom', $command, true)
            && preg_grep('/\A--snapshot=[0-9A-F-]+\z/i', $command) !== []
            && ! in_array(config('database.connections.pgsql.password'), $command, true)
            && $process->environment === ['PGPASSWORD' => config('database.connections.pgsql.password')];
    });
});

it('keeps the newest backup of each of the last days and weeks, and deletes the rest', function (): void {
    config(['awez.backups.keep_daily' => 2, 'awez.backups.keep_weekly' => 1]);
    $disk = Storage::disk('backups');

    foreach (['20261201-011500', '20261205-011500', '20261207-011500'] as $name) {
        $disk->put("database/{$name}.dump", 'old');
        $disk->put("database/{$name}.json", '{}');
    }

    // A dump whose manifest never arrived: an old one goes, last night's may still be uploading.
    $disk->put('database/20261203-011500.dump', 'cut short');
    $disk->put('database/20261207-200000.dump', 'cut short an hour ago');

    app(BackUpDatabase::class)->handle();

    expect(collect($disk->files('database'))->sort()->values()->all())->toBe([
        'database/20261207-011500.dump', 'database/20261207-011500.json',
        'database/20261207-200000.dump',
        'database/20261208-011500.dump', 'database/20261208-011500.json',
    ]);
});

it('fails loudly and stores nothing when pg_dump fails', function (): void {
    Process::fake(fn (): mixed => Process::result(errorOutput: 'pg_dump: error: connection refused', exitCode: 1));

    expect(fn () => app(BackUpDatabase::class)->handle())->toThrow(BackupFailed::class, 'connection refused');

    expect(Storage::disk('backups')->allFiles())->toBe([])
        ->and(File::files($this->work))->toBe([]);
});

it('does not count an empty dump as a backup', function (): void {
    $this->dumped = '';

    expect(fn () => app(BackUpDatabase::class)->handle())->toThrow(BackupFailed::class);
    expect(Storage::disk('backups')->allFiles())->toBe([]);
});

it('warns while backups stay on the server, and not once they go to R2', function (bool $remote): void {
    config(['awez.backups.remote' => $remote]);
    Log::spy();

    app(BackUpDatabase::class)->handle();

    Log::shouldHaveReceived('info')->once();
    $remote ? Log::shouldNotHaveReceived('warning') : Log::shouldHaveReceived('warning')->once();
})->with([false, true]);

it('is a command the scheduler runs every night, in production only', function (): void {
    $this->artisan('awez:backup-database')
        ->expectsOutputToContain('database/20261208-011500.dump')
        ->assertSuccessful();

    $event = collect(Schedule::events())->first(fn ($event): bool => str_contains((string) $event->command, 'awez:backup-database'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('15 3 * * *')
        ->and($event->timezone)->toBe('Africa/Cairo')
        ->and($event->environments)->toBe(['production']);
});
