<?php

declare(strict_types=1);

namespace App\Domains\Operations\Data;

use Spatie\LaravelData\Data;

/**
 * What a restore drill found: the backup it restored, and every table whose rows differ from
 * the backup's manifest (`expected` and `restored`; a missing table is restored as null).
 */
final class DrillResult extends Data
{
    /**
     * @param  array<string, array{expected: int, restored: int|null}>  $differences
     */
    public function __construct(
        public readonly BackupManifest $manifest,
        public readonly array $differences,
        public readonly float $restore_seconds,
    ) {}

    public function passed(): bool
    {
        return $this->differences === [];
    }
}
