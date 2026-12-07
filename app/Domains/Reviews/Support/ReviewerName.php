<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Support;

use Illuminate\Support\Str;

/**
 * How a reviewer is named in public: the first name and the first letter of the next one
 * ("منى إ."), never the whole name. Pure.
 */
final class ReviewerName
{
    public static function short(string $name): string
    {
        // Squished: no spaces around it, one between its words; an empty name is one empty word.
        $words = explode(' ', Str::squish($name));

        return isset($words[1])
            ? $words[0].' '.mb_substr($words[1], 0, 1).'.'
            : $words[0];
    }
}
