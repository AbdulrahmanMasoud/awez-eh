<?php

declare(strict_types=1);

namespace App\Domains\Requests\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account replies once to a request; it edits that reply afterwards.
 */
final class AlreadyReplied extends DomainException
{
    public function __construct()
    {
        parent::__construct('already_replied', 'errors.already_replied', Response::HTTP_CONFLICT);
    }
}
