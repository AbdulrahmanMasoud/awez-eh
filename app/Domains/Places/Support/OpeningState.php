<?php

declare(strict_types=1);

namespace App\Domains\Places\Support;

use Carbon\CarbonImmutable;

/**
 * Whether a place is open at a moment, and when that changes next: when it closes if it is open,
 * when it opens if it is closed. The moment of change is in UTC, as every moment is.
 */
final readonly class OpeningState
{
    public function __construct(
        public bool $open,
        /** Null for a place that never closes, and for a closed one with no opening ahead. */
        public ?CarbonImmutable $changesAt,
    ) {}

    public function alwaysOpen(): bool
    {
        return $this->open && ! $this->changesAt instanceof CarbonImmutable;
    }
}
