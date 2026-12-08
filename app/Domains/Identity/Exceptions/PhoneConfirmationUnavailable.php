<?php

declare(strict_types=1);

namespace App\Domains\Identity\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * No way to prove a number works now: the static code is chosen but not set, or past its end (step 4.5).
 */
final class PhoneConfirmationUnavailable extends DomainException
{
    public function __construct()
    {
        parent::__construct('phone_confirmation_unavailable', 'errors.phone_confirmation_unavailable', Response::HTTP_CONFLICT);
    }
}
