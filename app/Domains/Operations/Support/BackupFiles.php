<?php

declare(strict_types=1);

namespace App\Domains\Operations\Support;

use Carbon\CarbonImmutable;

/**
 * How a backup is named on the `backups` disk: `database/20261208-011500.dump` (the UTC time it
 * was taken) and, beside it, its manifest `database/20261208-011500.json`. A backup counts only
 * once its manifest is there: the manifest is written last.
 */
final class BackupFiles
{
    public const string DIRECTORY = 'database';

    private const string TIME_FORMAT = 'Ymd-His';

    private const string MANIFEST = '/\A'.self::DIRECTORY.'\/(\d{8}-\d{6})\.json\z/';

    public static function name(CarbonImmutable $takenAt): string
    {
        return $takenAt->utc()->format(self::TIME_FORMAT);
    }

    public static function dump(string $name): string
    {
        return self::DIRECTORY.'/'.$name.'.dump';
    }

    public static function manifest(string $name): string
    {
        return self::DIRECTORY.'/'.$name.'.json';
    }

    /**
     * The backups among a disk's files, with the time each was taken.
     *
     * @param  list<string>  $paths
     * @return array<string, CarbonImmutable> by name
     */
    public static function among(array $paths): array
    {
        $backups = [];

        foreach ($paths as $path) {
            if (preg_match(self::MANIFEST, $path, $match) !== 1) {
                continue;
            }

            $takenAt = CarbonImmutable::createFromFormat('!'.self::TIME_FORMAT, $match[1], 'UTC');

            if ($takenAt instanceof CarbonImmutable) {
                $backups[$match[1]] = $takenAt;
            }
        }

        return $backups;
    }
}
