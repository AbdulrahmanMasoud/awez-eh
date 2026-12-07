<?php

declare(strict_types=1);

namespace App\Domains\Operations\Actions;

use App\Domains\Operations\Data\BackupManifest;
use App\Domains\Operations\Exceptions\BackupFailed;
use App\Domains\Operations\Support\BackupFiles;
use App\Domains\Operations\Support\BackupRetention;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * The nightly database backup (step 4.4): a custom-format `pg_dump` and, beside it, a manifest
 * of every table's rows counted in the very snapshot the dump was taken from, so a restore can
 * be checked row for row. Both go to the `backups` disk; then the backups past their keep are
 * deleted. The manifest is written last: a dump without one is not a backup.
 */
final readonly class BackUpDatabase
{
    /** A dump left without its manifest (an upload cut short) is removed after this long. */
    private const int ORPHAN_HOURS = 24;

    public function handle(): BackupManifest
    {
        $takenAt = CarbonImmutable::now();
        $name = BackupFiles::name($takenAt);
        $workFile = $this->workFile($name);
        $disk = Storage::disk(Config::string('awez.backups.disk'));

        try {
            $tables = $this->dump($workFile);
            $manifest = new BackupManifest(
                name: $name,
                taken_at: $takenAt->utc()->toIso8601String(),
                database: Config::string('database.connections.'.Config::string('database.default').'.database'),
                revision: Config::string('awez.release.revision'),
                dump: BackupFiles::dump($name),
                size_bytes: File::size($workFile),
                sha256: (string) File::hash($workFile, 'sha256'),
                tables: $tables,
            );

            $this->store($disk, $manifest, $workFile);
        } finally {
            File::delete($workFile);
        }

        $deleted = $this->prune($disk, $takenAt);

        Log::info('Database backup taken.', ['backup' => $name, 'bytes' => $manifest->size_bytes, 'tables' => count($tables), 'rows' => $manifest->rows(), 'deleted' => $deleted]);

        if (! Config::boolean('awez.backups.remote')) {
            Log::warning('The database backup is kept on this server only: set BACKUP_S3_* so it survives the server (docs/DEPLOY.md, Backups).');
        }

        return $manifest;
    }

    /**
     * Runs pg_dump inside a snapshot this connection exported and keeps open, and counts every
     * table in that same snapshot: the manifest describes the dump exactly, whatever is written
     * meanwhile.
     *
     * @return array<string, int>
     */
    private function dump(string $workFile): array
    {
        $settings = Config::array('database.connections.'.Config::string('database.default'));
        $connection = DB::build($settings);

        if (! $connection instanceof Connection) {
            throw BackupFailed::because('The backup could not open its own database connection.');
        }

        try {
            $connection->beginTransaction();
            $connection->statement('set transaction isolation level repeatable read, read only');
            $snapshot = $connection->scalar('select pg_export_snapshot()');

            if (! is_string($snapshot) || preg_match('/\A[0-9A-F-]+\z/i', $snapshot) !== 1) {
                throw BackupFailed::because('PostgreSQL exported no snapshot for the backup.');
            }

            $result = Process::timeout(Config::integer('awez.backups.timeout_seconds'))
                ->env(['PGPASSWORD' => $this->string($settings, 'password')])
                ->run([
                    'pg_dump', '--format=custom', '--snapshot='.$snapshot,
                    '--host', $this->string($settings, 'host'),
                    '--port', $this->string($settings, 'port'),
                    '--username', $this->string($settings, 'username'),
                    '--dbname', $this->string($settings, 'database'),
                    '--file', $workFile,
                ]);

            if ($result->failed() || ! File::exists($workFile) || File::size($workFile) === 0) {
                throw BackupFailed::because('pg_dump failed: '.trim($result->errorOutput()));
            }

            return $this->countTables($connection);
        } finally {
            $connection->rollBack();
            $connection->disconnect();
        }
    }

    /**
     * The app's own tables: those an extension owns (PostGIS's spatial_ref_sys) are not in a
     * dump, the extension brings them back.
     *
     * @return array<string, int>
     */
    private function countTables(Connection $connection): array
    {
        $names = $connection->select(<<<'SQL'
            select c.relname as name
            from pg_class c
            join pg_namespace n on n.oid = c.relnamespace
            where n.nspname = 'public' and c.relkind in ('r', 'p')
              and not exists (select 1 from pg_depend d where d.objid = c.oid and d.deptype = 'e')
            order by c.relname
            SQL);

        $tables = [];

        foreach ($names as $row) {
            $name = is_object($row) ? ($row->name ?? null) : null;

            if (is_string($name)) {
                $tables[$name] = $connection->table($name)->count();
            }
        }

        return $tables;
    }

    private function store(Filesystem $disk, BackupManifest $manifest, string $workFile): void
    {
        $stream = fopen($workFile, 'rb');

        if ($stream === false) {
            throw BackupFailed::because('The dump could not be read back for its upload.');
        }

        try {
            $disk->writeStream($manifest->dump, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $disk->put(BackupFiles::manifest($manifest->name), $manifest->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return list<string> the backups deleted
     */
    private function prune(Filesystem $disk, CarbonImmutable $now): array
    {
        $files = array_values($disk->files(BackupFiles::DIRECTORY));
        $backups = BackupFiles::among($files);

        $expired = new BackupRetention(
            Config::integer('awez.backups.keep_daily'),
            Config::integer('awez.backups.keep_weekly'),
            Config::string('awez.backups.timezone'),
        )->expired($backups);

        foreach ($expired as $name) {
            // The manifest first: a backup stops counting before its dump goes.
            $disk->delete([BackupFiles::manifest($name), BackupFiles::dump($name)]);
        }

        // Dumps whose upload was cut short before the manifest.
        foreach (BackupFiles::among(str_replace('.dump', '.json', $files)) as $name => $takenAt) {
            if (! isset($backups[$name]) && $takenAt->diffInHours($now) >= self::ORPHAN_HOURS) {
                $disk->delete(BackupFiles::dump($name));
            }
        }

        return $expired;
    }

    private function workFile(string $name): string
    {
        $directory = Config::string('awez.backups.work_path');
        File::ensureDirectoryExists($directory);

        return $directory.'/'.$name.'.dump';
    }

    /**
     * @param  array<array-key, mixed>  $settings
     */
    private function string(array $settings, string $key): string
    {
        $value = $settings[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
