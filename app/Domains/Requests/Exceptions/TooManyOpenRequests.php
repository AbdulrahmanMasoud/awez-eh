<?php

declare(strict_types=1);

namespace App\Domains\Requests\Exceptions;

use App\Exceptions\DomainException;

/**
 * The account already has as many open requests as the settings allow.
 */
final class TooManyOpenRequests extends DomainException
{
    public function __construct(private readonly int $limit)
    {
        parent::__construct('too_many_open_requests', 'errors.too_many_open_requests');
    }

    public function errors(): array
    {
        return ['limit' => $this->limit];
    }
}
