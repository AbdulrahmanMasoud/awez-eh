<?php

declare(strict_types=1);

namespace App\Domains\Services\Enums;

/**
 * The orders of the public list of craftsmen. `nearest` needs the resident's location.
 */
enum ProviderSort: string
{
    case Rating = 'rating';
    case Nearest = 'nearest';
    case JobsDone = 'jobs_done';
    case Newest = 'newest';
}
