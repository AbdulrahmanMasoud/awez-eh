<?php

declare(strict_types=1);

namespace App\Domains\Operations\Data;

use Spatie\LaravelData\Data;

/**
 * What a backup says about itself, stored beside the dump: enough to know a restore brought
 * everything back (every table and its rows, counted in the dump's own snapshot) and that the
 * file is the one that was written (its size and SHA-256).
 */
final class BackupManifest extends Data
{
    /**
     * @param  array<string, int>  $tables  rows by table
     */
    public function __construct(
        public readonly string $name,
        public readonly string $taken_at,
        public readonly string $database,
        public readonly string $revision,
        public readonly string $dump,
        public readonly int $size_bytes,
        public readonly string $sha256,
        public readonly array $tables,
    ) {}

    public function rows(): int
    {
        return array_sum($this->tables);
    }
}
