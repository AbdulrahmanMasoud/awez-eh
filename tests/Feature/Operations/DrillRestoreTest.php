<?php

declare(strict_types=1);

use App\Domains\Operations\Actions\DrillRestore;
use App\Domains\Operations\Contracts\RestoreTarget;
use App\Domains\Operations\Exceptions\BackupFailed;
use App\Domains\Operations\Support\PostgresRestoreTarget;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * A throwaway database that remembers what was done to it and answers with the rows it is told to.
 */
final class FakeRestoreTarget implements RestoreTarget
{
    public int $resets = 0;

    /**
     * @param  array<string, int|null>  $restored
     */
    public function __construct(public array $restored) {}

    public function reset(): void
    {
        $this->resets++;
    }

    public function rows(array $tables): array
    {
        return array_map(fn (string $table): ?int => $this->restored[$table] ?? null, array_combine($tables, $tables));
    }

    public function connection(): array
    {
        return ['host' => 'restore-drill-db', 'port' => 5432, 'database' => 'drill', 'username' => 'drill', 'password' => 'drill-password'];
    }
}

/**
 * @param  array<string, int>  $tables
 */
function storeBackup(string $name, array $tables, string $dump = 'a dump', ?string $sha256 = null): void
{
    Storage::disk('backups')->put("database/{$name}.dump", $dump);
    Storage::disk('backups')->put("database/{$name}.json", json_encode([
        'name' => $name, 'taken_at' => '2026-12-08T01:15:00+00:00', 'database' => 'awez_eh', 'revision' => '1a2b3c4',
        'dump' => "database/{$name}.dump", 'size_bytes' => strlen($dump), 'sha256' => $sha256 ?? hash('sha256', $dump), 'tables' => $tables,
    ], JSON_THROW_ON_ERROR));
}

beforeEach(function (): void {
    Storage::fake('backups');
    $this->work = storage_path('framework/testing/drill-'.bin2hex(random_bytes(4)));
    config(['awez.backups.work_path' => $this->work]);
    Process::fake();
});

afterEach(function (): void {
    File::deleteDirectory($this->work);
});

it('restores the latest backup into the throwaway database and finds every row', function (): void {
    storeBackup('20261207-011500', ['users' => 1]);
    storeBackup('20261208-011500', ['users' => 12, 'properties' => 40, 'leads' => 0]);
    $target = new FakeRestoreTarget(['users' => 12, 'properties' => 40, 'leads' => 0]);
    $this->app->instance(RestoreTarget::class, $target);

    $result = app(DrillRestore::class)->handle();

    expect($result->passed())->toBeTrue()
        ->and($result->manifest->name)->toBe('20261208-011500')
        ->and($result->manifest->rows())->toBe(52)
        ->and($target->resets)->toBe(1)
        ->and(File::files($this->work))->toBe([]);

    Process::assertRan(function (PendingProcess $process): bool {
        $command = (array) $process->command;

        return $command[0] === 'pg_restore'
            && array_slice($command, 1, 3) === ['--no-owner', '--no-privileges', '--exit-on-error']
            && in_array('restore-drill-db', $command, true) && in_array('drill', $command, true)
            && ! in_array('drill-password', $command, true)
            && str_ends_with(end($command), 'drill-20261208-011500.dump')
            && $process->environment === ['PGPASSWORD' => 'drill-password'];
    });
});

it('names every table that came back different, or not at all', function (): void {
    storeBackup('20261208-011500', ['users' => 12, 'properties' => 40, 'leads' => 3, 'places' => 0]);
    $this->app->instance(RestoreTarget::class, new FakeRestoreTarget(['users' => 12, 'properties' => 39, 'places' => 0]));

    $result = app(DrillRestore::class)->handle();

    expect($result->passed())->toBeFalse()
        ->and($result->differences)->toBe([
            'properties' => ['expected' => 40, 'restored' => 39],
            'leads' => ['expected' => 3, 'restored' => null],
        ]);

    $this->artisan('awez:restore-drill')
        ->expectsOutputToContain('differs from the manifest')
        ->assertFailed();
});

it('refuses a dump that does not match its manifest, before the database is emptied', function (): void {
    storeBackup('20261208-011500', ['users' => 12], dump: 'changed', sha256: hash('sha256', 'the original'));
    $target = new FakeRestoreTarget(['users' => 12]);
    $this->app->instance(RestoreTarget::class, $target);

    expect(fn () => app(DrillRestore::class)->handle())->toThrow(BackupFailed::class, 'SHA-256');

    expect($target->resets)->toBe(0)
        ->and(File::files($this->work))->toBe([]);
    Process::assertNothingRan();
});

it('says so when there is no backup, a dump is missing, or pg_restore fails', function (): void {
    $this->app->instance(RestoreTarget::class, new FakeRestoreTarget([]));

    expect(fn () => app(DrillRestore::class)->handle())->toThrow(BackupFailed::class, 'no backup');

    storeBackup('20261208-011500', ['users' => 1]);
    Storage::disk('backups')->delete('database/20261208-011500.dump');
    expect(fn () => app(DrillRestore::class)->handle())->toThrow(BackupFailed::class, 'missing');

    storeBackup('20261208-011500', ['users' => 1]);
    Process::fake(fn (): mixed => Process::result(errorOutput: 'pg_restore: error: could not connect', exitCode: 1));
    expect(fn () => app(DrillRestore::class)->handle())->toThrow(BackupFailed::class, 'could not connect');
    expect(File::files($this->work))->toBe([]);
});

it('passes as a command when every table matches', function (): void {
    storeBackup('20261208-011500', ['users' => 12]);
    $this->app->instance(RestoreTarget::class, new FakeRestoreTarget(['users' => 12]));

    $this->artisan('awez:restore-drill')
        ->expectsOutputToContain('Every table was restored')
        ->assertSuccessful();
});

it('never takes the app\'s own database as the throwaway one', function (): void {
    $app = config('database.connections.pgsql');
    config(['awez.backups.drill' => ['host' => $app['host'], 'port' => (int) $app['port'], 'database' => $app['database'], 'username' => $app['username'], 'password' => $app['password']]]);
    storeBackup('20261208-011500', ['users' => 12]);

    expect(fn (): array => new PostgresRestoreTarget()->connection())->toThrow(BackupFailed::class, 'own database')
        ->and(fn () => app(DrillRestore::class)->handle())->toThrow(BackupFailed::class, 'own database');

    Process::assertNothingRan();
});

it('needs a throwaway database to be named', function (array $drill): void {
    config(['awez.backups.drill' => $drill]);

    expect(fn (): array => new PostgresRestoreTarget()->connection())->toThrow(BackupFailed::class, 'RESTORE_DB_HOST');
})->with([
    'nothing set' => [['host' => null, 'port' => 5432, 'database' => null, 'username' => null, 'password' => null]],
    'no database' => [['host' => 'restore-drill-db', 'port' => 5432, 'database' => '', 'username' => 'drill', 'password' => 'drill']],
]);

it('accepts another database on another host', function (): void {
    config(['awez.backups.drill' => ['host' => 'restore-drill-db', 'port' => 5432, 'database' => 'drill', 'username' => 'drill', 'password' => 'drill']]);

    expect(new PostgresRestoreTarget()->connection())->toBe(['host' => 'restore-drill-db', 'port' => 5432, 'database' => 'drill', 'username' => 'drill', 'password' => 'drill']);
});
