<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Exceptions;

use App\Exceptions\DomainException;

/**
 * The account sent as many reports in the last 24 hours as the settings allow.
 */
final class TooManyReports extends DomainException
{
    public function __construct(private readonly int $limit)
    {
        parent::__construct('too_many_reports', 'errors.too_many_reports');
    }

    public function errors(): array
    {
        return ['limit' => $this->limit];
    }
}
