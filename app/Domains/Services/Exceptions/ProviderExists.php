<?php

declare(strict_types=1);

namespace App\Domains\Services\Exceptions;

use App\Domains\Moderation\Enums\ContentStatus;
use App\Exceptions\DomainException;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account has one craftsman's profile: a second is refused, and the client is told the status
 * of the one that exists (an archived one is closed for good, DECISIONS 120).
 */
final class ProviderExists extends DomainException
{
    public function __construct(private readonly ContentStatus $contentStatus)
    {
        parent::__construct('provider_exists', 'errors.provider_exists', Response::HTTP_CONFLICT);
    }

    public function errors(): array
    {
        return ['status' => $this->contentStatus->value];
    }
}
