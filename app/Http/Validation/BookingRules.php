<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Domains\Bookings\Data\NewBooking;
use Carbon\CarbonImmutable;

/**
 * The rules of what a booking is asked with: a time with its offset, and short notes.
 */
final class BookingRules
{
    public const int MIN_REASON = 3;

    /** `P` reads +02:00 and `p` reads Z; `.v` is the milliseconds a browser adds. */
    private const string FORMATS = 'Y-m-d\TH:i:sP,Y-m-d\TH:i:sp,Y-m-d\TH:i:s.vP,Y-m-d\TH:i:s.vp';

    /**
     * ISO 8601 with an offset or `Z`, with or without milliseconds: a time without an offset
     * would be read on the server's clock, not the resident's.
     *
     * @return list<string>
     */
    public static function time(): array
    {
        return ['required', 'string', 'date_format:'.self::FORMATS];
    }

    /**
     * @return list<string>
     */
    public static function note(): array
    {
        return ['nullable', 'string', 'max:'.NewBooking::NOTE_MAX_LENGTH];
    }

    public static function parse(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time)->utc();
    }

    public static function optional(mixed $text): ?string
    {
        return is_string($text) && trim($text) !== '' ? trim($text) : null;
    }

    /**
     * @return array<string, string>
     */
    public static function attributeNames(): array
    {
        return SharedRules::attributeNames('bookings.attributes');
    }
}
