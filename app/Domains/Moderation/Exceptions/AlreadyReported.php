<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account has one open report per item: a second waits for the first to be decided.
 */
final class AlreadyReported extends DomainException
{
    public function __construct()
    {
        parent::__construct('already_reported', 'errors.already_reported', Response::HTTP_CONFLICT);
    }
}
