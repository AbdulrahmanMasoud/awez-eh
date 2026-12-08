<?php

declare(strict_types=1);

namespace App\Domains\Identity\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A way of signing in that an admin turned off in the panel's sign-in settings (step 4.5).
 */
final class SignInMethodDisabled extends DomainException
{
    public function __construct()
    {
        parent::__construct('sign_in_method_disabled', 'errors.sign_in_method_disabled', Response::HTTP_FORBIDDEN);
    }
}
