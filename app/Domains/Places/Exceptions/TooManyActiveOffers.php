<?php

declare(strict_types=1);

namespace App\Domains\Places\Exceptions;

use App\Exceptions\DomainException;

/**
 * The place already has as many offers that have not ended as the settings allow.
 */
final class TooManyActiveOffers extends DomainException
{
    public function __construct(private readonly int $limit)
    {
        parent::__construct('too_many_active_offers', 'errors.too_many_active_offers');
    }

    public function errors(): array
    {
        return ['limit' => $this->limit];
    }
}
