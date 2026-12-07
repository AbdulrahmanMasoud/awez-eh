<?php

declare(strict_types=1);

namespace App\Domains\Operations\Exceptions;

use RuntimeException;

/**
 * A backup or a restore drill could not finish. Not a resident's mistake: it is reported, and
 * the scheduled run fails.
 */
final class BackupFailed extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
