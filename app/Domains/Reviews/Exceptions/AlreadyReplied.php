<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The craftsman answers a review once.
 */
final class AlreadyReplied extends DomainException
{
    public function __construct()
    {
        parent::__construct('review_already_answered', 'errors.review_already_answered', Response::HTTP_CONFLICT);
    }
}
