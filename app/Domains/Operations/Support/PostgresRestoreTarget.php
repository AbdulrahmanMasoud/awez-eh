<?php

declare(strict_types=1);

namespace App\Domains\Operations\Support;

use App\Domains\Operations\Contracts\RestoreTarget;
use App\Domains\Operations\Exceptions\BackupFailed;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * The drill's database, from `awez.backups.drill` (RESTORE_DB_*). It is emptied before every
 * drill, so it refuses to be the database the app itself uses.
 */
final class PostgresRestoreTarget implements RestoreTarget
{
    private ?Connection $connection = null;

    public function reset(): void
    {
        $this->open()->unprepared('drop schema if exists public cascade; create schema public;');
    }

    public function rows(array $tables): array
    {
        $connection = $this->open();
        $present = $connection->table('pg_tables')->where('schemaname', 'public')->pluck('tablename')->all();
        $rows = [];

        foreach ($tables as $table) {
            $rows[$table] = in_array($table, $present, true) ? $connection->table($table)->count() : null;
        }

        return $rows;
    }

    public function connection(): array
    {
        $drill = Config::array('awez.backups.drill');
        $host = $drill['host'] ?? null;
        $database = $drill['database'] ?? null;
        $username = $drill['username'] ?? null;
        $password = $drill['password'] ?? null;
        $port = $drill['port'] ?? null;

        if (! is_string($host) || $host === '' || ! is_string($database) || $database === '' || ! is_string($username) || $username === '' || ! is_string($password) || ! is_int($port)) {
            throw BackupFailed::because('The restore drill has no database to restore into: set RESTORE_DB_HOST, RESTORE_DB_DATABASE, RESTORE_DB_USERNAME and RESTORE_DB_PASSWORD (bin/restore-drill does).');
        }

        $app = Config::array('database.connections.'.Config::string('database.default'));

        if (($app['host'] ?? null) === $host && (int) (is_numeric($app['port'] ?? null) ? $app['port'] : 0) === $port && ($app['database'] ?? null) === $database) {
            throw BackupFailed::because('The restore drill was pointed at the app\'s own database, which it would empty. It restores into a throwaway database only.');
        }

        return ['host' => $host, 'port' => $port, 'database' => $database, 'username' => $username, 'password' => $password];
    }

    private function open(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $connection = DB::build([
            'driver' => 'pgsql',
            'charset' => 'utf8',
            'search_path' => 'public',
            ...$this->connection(),
        ]);

        if (! $connection instanceof Connection) {
            throw BackupFailed::because('The restore drill could not open its throwaway database.');
        }

        return $this->connection = $connection;
    }
}
