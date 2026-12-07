<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The time the craftsman had to answer the urgent request has passed.
 */
final class UrgentWindowClosed extends DomainException
{
    public function __construct()
    {
        parent::__construct('urgent_window_closed', 'errors.urgent_window_closed', Response::HTTP_CONFLICT);
    }
}
