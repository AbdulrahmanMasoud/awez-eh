<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A booking gets one review.
 */
final class AlreadyReviewed extends DomainException
{
    public function __construct()
    {
        parent::__construct('already_reviewed', 'errors.already_reviewed', Response::HTTP_CONFLICT);
    }
}
