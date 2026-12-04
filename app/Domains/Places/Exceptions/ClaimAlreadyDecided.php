<?php

declare(strict_types=1);

namespace App\Domains\Places\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A claim is decided once: approved or rejected, it does not move again.
 */
final class ClaimAlreadyDecided extends DomainException
{
    public function __construct()
    {
        parent::__construct('claim_already_decided', 'errors.claim_already_decided', Response::HTTP_CONFLICT);
    }
}
