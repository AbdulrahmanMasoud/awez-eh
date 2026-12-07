<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The resident made as many urgent requests in a day as the settings allow.
 */
final class TooManyUrgentRequests extends DomainException
{
    public function __construct(private readonly int $limit)
    {
        parent::__construct('too_many_urgent_requests', 'errors.too_many_urgent_requests', Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function errors(): array
    {
        return ['limit' => $this->limit];
    }
}
