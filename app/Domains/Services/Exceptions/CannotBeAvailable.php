<?php

declare(strict_types=1);

namespace App\Domains\Services\Exceptions;

use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The craftsman may not take urgent jobs yet: the profile is not published, or not verified
 * while the settings ask for it.
 */
final class CannotBeAvailable extends DomainException
{
    public const string NOT_PUBLISHED = 'not_published';

    public const string NOT_VERIFIED = 'not_verified';

    public function __construct(private readonly string $reason)
    {
        parent::__construct('cannot_be_available', "errors.cannot_be_available.{$reason}", Response::HTTP_CONFLICT);
    }

    public function errors(): array
    {
        return ['reason' => $this->reason];
    }
}
