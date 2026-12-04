<?php

declare(strict_types=1);

namespace App\Domains\Services\Enums;

/**
 * What moves a craftsman's verification (VerificationFlow): the craftsman asks, a moderator decides.
 */
enum VerificationAction: string
{
    case Request = 'request';
    case Approve = 'approve';
    case Reject = 'reject';
}
