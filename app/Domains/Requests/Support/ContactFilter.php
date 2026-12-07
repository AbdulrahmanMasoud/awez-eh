<?php

declare(strict_types=1);

namespace App\Domains\Requests\Support;

use App\Domains\Requests\Enums\ContactDetail;
use IntlChar;

/**
 * The simple text filter of requests and replies: it finds a phone number or a link in what a
 * resident wrote, so contact goes through profiles and chat (and, for brokered deals, through the
 * platform). It reads digits of any script (ASCII, Eastern Arabic, Persian) and joins digits
 * written apart ("010 1234 5678", "0 1 0 ..."). It does not try to read numbers spelled in words
 * or links written around ("dot com"): reports handle those.
 */
final class ContactFilter
{
    /** What may stand between two digits of one number: spaces, dashes, dots, brackets, a tatweel, invisible marks. */
    private const string BETWEEN_DIGITS = '/(?<=\d)[\s\p{Z}\p{Cf}\p{Pd}.()\[\]_\/\\\\,،·•*~ـ]{1,3}(?=\d)/u';

    /**
     * A number that reads as a phone: ten digits or more from a zero (01012345678, 0482601234,
     * 00201...), a mobile without its zero (1012345678), any eleven digits, or a plus and ten.
     * A price never starts with a zero, and a price of eleven digits is a hundred billion.
     */
    private const string PHONE = '/(?<!\d)(?:0\d{9,}|1[0125]\d{8}|\d{11,})(?!\d)|\+\d{10,}/';

    private const string TOP_LEVEL_DOMAINS = 'com|net|org|eg|me|io|co|app|ly|link|info|biz|xyz|site|online|shop|store|page|dev|tv|cc|gl|gg';

    public static function find(string $text): ?ContactDetail
    {
        $digits = (string) preg_replace_callback(
            '/\p{Nd}/u',
            fn (array $match): string => (string) IntlChar::charDigitValue($match[0]),
            $text,
        );
        // A plus sign opens a number; the brackets around an area code close before its digits.
        $joined = (string) preg_replace(self::BETWEEN_DIGITS, '', str_replace(['+ ', '('], ['+', ' '], $digits));

        if (preg_match(self::PHONE, $joined) === 1) {
            return ContactDetail::Phone;
        }

        return self::hasLink($text) ? ContactDetail::Link : null;
    }

    private static function hasLink(string $text): bool
    {
        return preg_match('/https?:\/\/|www\./i', $text) === 1
            || preg_match('/(?<![a-z0-9])[a-z0-9][a-z0-9\-]*(?:\.[a-z0-9\-]+)*\.(?:'.self::TOP_LEVEL_DOMAINS.')(?![a-z0-9])/i', $text) === 1;
    }
}
