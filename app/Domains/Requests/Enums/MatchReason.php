<?php

declare(strict_types=1);

namespace App\Domains\Requests\Enums;

/**
 * Why an account was shown a request: what it has that answers it.
 */
enum MatchReason: string
{
    /** A published craftsman's profile of the trade, whose service radius reaches the request. */
    case Provider = 'provider';
    /** A published place of the category, in the district or near the request. */
    case Place = 'place';
    /** A published property the platform does not broker, in the district or near the request. */
    case Property = 'property';

    public function label(): string
    {
        return (string) __("requests.match_reasons.{$this->value}");
    }
}
