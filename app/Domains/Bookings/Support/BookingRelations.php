<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Support;

/**
 * What the API reads of a booking, loaded together.
 */
final class BookingRelations
{
    /** @var list<string> */
    public const array SHOWN = ['bookable', 'resident.media', 'counterpart.media', 'review'];

    /** A booking's own page adds its timeline. */
    public const array WITH_TIMELINE = [...self::SHOWN, 'timeline'];
}
