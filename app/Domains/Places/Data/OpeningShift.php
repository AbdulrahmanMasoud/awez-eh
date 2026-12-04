<?php

declare(strict_types=1);

namespace App\Domains\Places\Data;

use Spatie\LaravelData\Data;

/**
 * One shift of a place's week: a weekday (0 is Sunday) and two Cairo wall-clock times, `HH:MM`.
 * A closing time that is not later than the opening time is on the next day.
 */
final class OpeningShift extends Data
{
    public function __construct(
        public readonly int $weekday,
        public readonly string $opensAt,
        public readonly string $closesAt,
    ) {}
}
