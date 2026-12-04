<?php

declare(strict_types=1);

namespace App\Domains\Services\Exceptions;

use App\Domains\Services\Enums\ProviderVerification;
use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The verification cannot move this way now (VerificationFlow): a request is already waiting, the
 * craftsman is already verified, or a moderator decided it first. The client gets where it stands.
 */
final class VerificationNotAllowed extends DomainException
{
    public function __construct(private readonly ProviderVerification $verification)
    {
        parent::__construct('verification_not_allowed', 'errors.verification_not_allowed', Response::HTTP_CONFLICT);
    }

    public function errors(): array
    {
        return ['verification' => $this->verification->value];
    }
}
