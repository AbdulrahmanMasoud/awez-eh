<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The craftsman already answered this urgent request.
 */
final class UrgentAlreadyAnswered extends DomainException
{
    public function __construct()
    {
        parent::__construct('urgent_already_answered', 'errors.urgent_already_answered', Response::HTTP_CONFLICT);
    }
}
