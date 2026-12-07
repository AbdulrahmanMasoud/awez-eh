<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Data;

use App\Support\Geo\Point;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * What a resident asks for when booking: a time, and for a craftsman's visit where to come,
 * what for, and which reply to a request it follows, if any.
 */
final class NewBooking extends Data
{
    public const int NOTE_MAX_LENGTH = 500;

    public const int ADDRESS_MAX_LENGTH = 255;

    public function __construct(
        public readonly CarbonImmutable $scheduledAt,
        public readonly ?string $note = null,
        public readonly ?string $addressNote = null,
        public readonly ?Point $location = null,
        public readonly ?Money $estimatedPrice = null,
        public readonly ?string $requestReplyId = null,
    ) {}
}
