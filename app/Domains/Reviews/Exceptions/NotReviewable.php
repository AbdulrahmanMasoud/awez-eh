<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only a completed visit of a craftsman is reviewed: not a viewing, and not a booking that is not over.
 */
final class NotReviewable extends DomainException
{
    public function __construct()
    {
        parent::__construct('not_reviewable', 'errors.not_reviewable', Response::HTTP_CONFLICT);
    }
}
