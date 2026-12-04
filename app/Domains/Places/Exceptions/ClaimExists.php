<?php

declare(strict_types=1);

namespace App\Domains\Places\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The account already has a claim of this place waiting for a moderator.
 */
final class ClaimExists extends DomainException
{
    public function __construct()
    {
        parent::__construct('claim_exists', 'errors.claim_exists', Response::HTTP_CONFLICT);
    }
}
