<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The resident already has a booking that is not over for this property or craftsman.
 */
final class AlreadyBooked extends DomainException
{
    public function __construct()
    {
        parent::__construct('already_booked', 'errors.already_booked', Response::HTTP_CONFLICT);
    }
}
