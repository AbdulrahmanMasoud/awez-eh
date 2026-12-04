<?php

declare(strict_types=1);

namespace App\Domains\Places\Exceptions;

use App\Exceptions\DomainException;

/**
 * The place already has as many items as a menu or a shelf may hold.
 */
final class TooManyItems extends DomainException
{
    public function __construct(private readonly int $limit)
    {
        parent::__construct('too_many_items', 'errors.too_many_items');
    }

    public function errors(): array
    {
        return ['limit' => $this->limit];
    }
}
