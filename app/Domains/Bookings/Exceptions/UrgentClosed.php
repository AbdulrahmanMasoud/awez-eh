<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The urgent request is no longer waiting for a craftsman: one was chosen, it was cancelled, or nobody took it.
 */
final class UrgentClosed extends DomainException
{
    public function __construct()
    {
        parent::__construct('urgent_closed', 'errors.urgent_closed', Response::HTTP_CONFLICT);
    }
}
