<?php

declare(strict_types=1);

namespace App\Domains\Operations\Actions;

use App\Domains\Operations\Contracts\RestoreTarget;
use App\Domains\Operations\Data\BackupManifest;
use App\Domains\Operations\Data\DrillResult;
use App\Domains\Operations\Exceptions\BackupFailed;
use App\Domains\Operations\Support\BackupFiles;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * The restore drill (step 4.4): a backup nobody has restored is a hope. The latest backup is
 * downloaded, checked against its SHA-256, restored into a throwaway database, and every table
 * of its manifest is counted there. Nothing of the app's own database is touched.
 */
final readonly class DrillRestore
{
    public function __construct(private RestoreTarget $target) {}

    public function handle(): DrillResult
    {
        // Before anything is downloaded or emptied: the target is there, and is not the app's.
        $target = $this->target->connection();
        $disk = Storage::disk(Config::string('awez.backups.disk'));
        $manifest = $this->latest($disk);
        $workFile = $this->download($disk, $manifest);

        try {
            $this->target->reset();
            $started = microtime(true);

            $result = Process::timeout(Config::integer('awez.backups.timeout_seconds'))
                ->env(['PGPASSWORD' => $target['password']])
                ->run([
                    'pg_restore', '--no-owner', '--no-privileges', '--exit-on-error',
                    '--host', $target['host'],
                    '--port', (string) $target['port'],
                    '--username', $target['username'],
                    '--dbname', $target['database'],
                    $workFile,
                ]);

            if ($result->failed()) {
                throw BackupFailed::because('pg_restore failed: '.trim($result->errorOutput()));
            }

            $seconds = microtime(true) - $started;
            $restored = $this->target->rows(array_keys($manifest->tables));
        } finally {
            File::delete($workFile);
        }

        $differences = [];

        foreach ($manifest->tables as $table => $expected) {
            if (($restored[$table] ?? null) !== $expected) {
                $differences[$table] = ['expected' => $expected, 'restored' => $restored[$table] ?? null];
            }
        }

        return new DrillResult($manifest, $differences, round($seconds, 1));
    }

    private function latest(Filesystem $disk): BackupManifest
    {
        $backups = BackupFiles::among(array_values($disk->files(BackupFiles::DIRECTORY)));

        if ($backups === []) {
            throw BackupFailed::because('There is no backup to restore: run `php artisan awez:backup-database` first.');
        }

        arsort($backups);
        $json = $disk->get(BackupFiles::manifest(array_key_first($backups)));
        $data = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($data)) {
            throw BackupFailed::because('The latest backup\'s manifest cannot be read.');
        }

        return BackupManifest::from($data);
    }

    private function download(Filesystem $disk, BackupManifest $manifest): string
    {
        $directory = Config::string('awez.backups.work_path');
        File::ensureDirectoryExists($directory);
        $workFile = $directory.'/drill-'.$manifest->name.'.dump';
        $stream = $disk->exists($manifest->dump) ? $disk->readStream($manifest->dump) : null;

        if (! is_resource($stream)) {
            throw BackupFailed::because("The dump {$manifest->dump} is missing from the backups.");
        }

        $target = fopen($workFile, 'wb');

        if ($target === false) {
            throw BackupFailed::because("The drill could not write {$workFile}.");
        }

        stream_copy_to_stream($stream, $target);
        fclose($target);
        fclose($stream);

        if (! hash_equals($manifest->sha256, (string) File::hash($workFile, 'sha256'))) {
            File::delete($workFile);

            throw BackupFailed::because("The dump {$manifest->dump} does not match its manifest's SHA-256: it was changed or cut short.");
        }

        return $workFile;
    }
}
