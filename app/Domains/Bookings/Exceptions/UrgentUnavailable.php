<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The urgent craftsman is switched off (`awez.features.urgent`): the app hides it, and a request
 * that comes anyway is refused.
 */
final class UrgentUnavailable extends DomainException
{
    public function __construct()
    {
        parent::__construct('feature_unavailable', 'errors.feature_unavailable', Response::HTTP_FORBIDDEN);
    }
}
