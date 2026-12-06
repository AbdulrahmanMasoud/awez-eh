<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Enums;

use App\Domains\Moderation\Contracts\ListedReason;
use App\Domains\Moderation\Enums\Concerns\ListsReasons;

/**
 * The reasons moderators give most, in the reject form beside free text. The owner reads the
 * reason in their own language.
 */
enum RejectionReason: string implements ListedReason
{
    use ListsReasons;

    case UnclearPhotos = 'unclear_photos';
    case MissingDetails = 'missing_details';
    case WrongPrice = 'wrong_price';
    case Duplicate = 'duplicate';
    case WrongCategory = 'wrong_category';
    case ContactInText = 'contact_in_text';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return (string) __("moderation.rejection_reasons.{$this->value}", [], $locale);
    }
}
