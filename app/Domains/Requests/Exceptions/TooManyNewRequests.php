<?php

declare(strict_types=1);

namespace App\Domains\Requests\Exceptions;

use App\Exceptions\DomainException;

/**
 * The account wrote as many requests in the last 24 hours as the settings allow.
 */
final class TooManyNewRequests extends DomainException
{
    public function __construct(private readonly int $limit)
    {
        parent::__construct('too_many_new_requests', 'errors.too_many_new_requests');
    }

    public function errors(): array
    {
        return ['limit' => $this->limit];
    }
}
