<?php

declare(strict_types=1);

namespace App\Domains\Services\Enums;

use App\Domains\Moderation\Contracts\ListedReason;
use App\Domains\Moderation\Enums\Concerns\ListsReasons;

/**
 * Why a moderator most often refuses a craftsman's verification, in the form beside free text.
 * The craftsman reads the reason in their own language.
 */
enum VerificationRejectionReason: string implements ListedReason
{
    use ListsReasons;

    case UnclearPhoto = 'unclear_photo';
    case NameMismatch = 'name_mismatch';
    case ExpiredId = 'expired_id';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return (string) __("services.verification_rejection_reasons.{$this->value}", [], $locale);
    }
}
