<?php

declare(strict_types=1);

namespace App\Domains\Operations\Contracts;

/**
 * The throwaway database a restore drill fills: emptied first, then asked how many rows each
 * restored table holds. Never the app's own database (PostgresRestoreTarget refuses it).
 */
interface RestoreTarget
{
    /**
     * Removes everything in the database, extensions included.
     */
    public function reset(): void;

    /**
     * @param  list<string>  $tables
     * @return array<string, int|null> rows by table; null for a table that is not there
     */
    public function rows(array $tables): array;

    /**
     * What `pg_restore` needs to reach it.
     *
     * @return array{host: string, port: int, database: string, username: string, password: string}
     */
    public function connection(): array;
}
