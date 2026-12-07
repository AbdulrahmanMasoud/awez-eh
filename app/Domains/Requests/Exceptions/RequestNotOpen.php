<?php

declare(strict_types=1);

namespace App\Domains\Requests\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The request was closed or has expired: it takes no reply, no change of a reply, and cannot be closed again.
 */
final class RequestNotOpen extends DomainException
{
    public function __construct()
    {
        parent::__construct('request_not_open', 'errors.request_not_open', Response::HTTP_CONFLICT);
    }
}
