<?php

declare(strict_types=1);

namespace App\Domains\Places\Enums;

/**
 * Where a resident's claim of a place stands. Decided once: a refused resident may claim again
 * with a new claim.
 */
enum ClaimStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function isDecided(): bool
    {
        return $this !== self::Pending;
    }
}
