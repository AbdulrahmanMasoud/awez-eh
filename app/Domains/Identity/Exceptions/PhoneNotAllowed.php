<?php

declare(strict_types=1);

namespace App\Domains\Identity\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The static code lets in only the numbers the owner allowed (step 4.5).
 */
final class PhoneNotAllowed extends DomainException
{
    public function __construct()
    {
        parent::__construct('phone_not_allowed', 'errors.phone_not_allowed', Response::HTTP_FORBIDDEN);
    }
}
