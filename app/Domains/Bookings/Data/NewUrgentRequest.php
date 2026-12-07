<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Data;

use App\Support\Geo\Point;
use Spatie\LaravelData\Data;

final class NewUrgentRequest extends Data
{
    /**
     * @param  list<string>  $photos  Ids of the resident's uploads, in order.
     */
    public function __construct(
        public readonly string $tradeId,
        public readonly Point $location,
        public readonly ?string $note = null,
        public readonly ?string $addressNote = null,
        public readonly array $photos = [],
    ) {}
}
