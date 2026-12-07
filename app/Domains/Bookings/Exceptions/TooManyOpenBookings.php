<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The resident has as many bookings not yet over as the settings allow.
 */
final class TooManyOpenBookings extends DomainException
{
    public function __construct(private readonly int $limit)
    {
        parent::__construct('too_many_open_bookings', 'errors.too_many_open_bookings', Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function errors(): array
    {
        return ['limit' => $this->limit];
    }
}
