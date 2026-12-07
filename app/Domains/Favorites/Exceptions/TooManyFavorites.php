<?php

declare(strict_types=1);

namespace App\Domains\Favorites\Exceptions;

use App\Exceptions\DomainException;

/**
 * The account saved as many items as one account may.
 */
final class TooManyFavorites extends DomainException
{
    public function __construct(private readonly int $limit)
    {
        parent::__construct('too_many_favorites', 'errors.too_many_favorites');
    }

    public function errors(): array
    {
        return ['limit' => $this->limit];
    }
}
