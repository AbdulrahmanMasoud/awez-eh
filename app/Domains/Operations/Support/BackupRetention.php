<?php

declare(strict_types=1);

namespace App\Domains\Operations\Support;

use Carbon\CarbonImmutable;

/**
 * Which database backups to keep (step 4.4): the newest of each of the last `daily` days that
 * have a backup, and the newest of each of the last `weekly` weeks that have one. Days and
 * weeks are counted among the backups that exist, not from today: when backups stop for a
 * while, the old ones are not thrown away by the first one that works again.
 */
final readonly class BackupRetention
{
    public function __construct(
        private int $daily,
        private int $weekly,
        private string $timezone,
    ) {}

    /**
     * @param  array<string, CarbonImmutable>  $backups  when each was taken, by name
     * @return list<string> the names to delete, oldest first
     */
    public function expired(array $backups): array
    {
        uasort($backups, fn (CarbonImmutable $a, CarbonImmutable $b): int => $b <=> $a);

        $kept = [
            ...$this->newestOfEach($backups, 'Y-m-d', $this->daily),
            // ISO year and week: the week of 29 December may belong to the next year.
            ...$this->newestOfEach($backups, 'o-W', $this->weekly),
        ];

        return array_reverse(array_values(array_diff(array_keys($backups), $kept)));
    }

    /**
     * @param  array<string, CarbonImmutable>  $newestFirst
     * @return list<string>
     */
    private function newestOfEach(array $newestFirst, string $period, int $periods): array
    {
        $kept = [];

        foreach ($newestFirst as $name => $takenAt) {
            $key = $takenAt->setTimezone($this->timezone)->format($period);

            if (isset($kept[$key])) {
                continue;
            }

            if (count($kept) >= $periods) {
                break;
            }

            $kept[$key] = $name;
        }

        return array_values($kept);
    }
}
