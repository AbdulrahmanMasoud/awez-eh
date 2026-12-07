<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The resident already has an urgent request waiting for a craftsman.
 */
final class UrgentAlreadyOpen extends DomainException
{
    public function __construct()
    {
        parent::__construct('urgent_already_open', 'errors.urgent_already_open', Response::HTTP_CONFLICT);
    }
}
