<?php

declare(strict_types=1);

namespace App\Domains\Places\Exceptions;

use App\Exceptions\DomainException;

/**
 * Two shifts of the week share a moment: a place cannot open while it is open.
 */
final class OpeningHoursOverlap extends DomainException
{
    public function __construct()
    {
        parent::__construct('opening_hours_overlap', 'errors.opening_hours_overlap');
    }
}
