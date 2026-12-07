<?php

declare(strict_types=1);

namespace App\Domains\Requests\Enums;

use App\Domains\Moderation\Contracts\ListedReason;
use App\Domains\Moderation\Enums\Concerns\ListsReasons;

/**
 * The reasons admins give most for closing a request, in the form beside free text. The resident
 * reads the reason in their own language.
 */
enum RequestCloseReason: string implements ListedReason
{
    use ListsReasons;

    case Abuse = 'abuse';
    case Spam = 'spam';
    case NotARequest = 'not_a_request';
    case ContactDetails = 'contact_details';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return (string) __("requests.close_reasons.{$this->value}", [], $locale);
    }
}
