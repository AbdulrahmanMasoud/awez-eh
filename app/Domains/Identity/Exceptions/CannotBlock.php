<?php

declare(strict_types=1);

namespace App\Domains\Identity\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nobody blocks themself, an admin, the platform's account or an account that is gone.
 */
final class CannotBlock extends DomainException
{
    public function __construct()
    {
        parent::__construct('cannot_block', 'errors.cannot_block', Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
