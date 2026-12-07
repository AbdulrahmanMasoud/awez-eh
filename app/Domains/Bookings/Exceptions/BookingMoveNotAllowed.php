<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The booking is not in a status that allows this move, for this party.
 */
final class BookingMoveNotAllowed extends DomainException
{
    public function __construct()
    {
        parent::__construct('booking_move_not_allowed', 'errors.booking_move_not_allowed', Response::HTTP_CONFLICT);
    }
}
