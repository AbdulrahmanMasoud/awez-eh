<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the report names is not there for this account: missing, not public, or its own. One
 * answer for all three, so a report cannot be used to learn what exists.
 */
final class NothingToReport extends DomainException
{
    public function __construct()
    {
        parent::__construct('not_found', 'errors.not_found', Response::HTTP_NOT_FOUND);
    }
}
