<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Support;

final class UrgentRelations
{
    /**
     * What the resident's view of an urgent request shows.
     *
     * @var list<string>
     */
    public const array REQUEST = ['trade', 'media', 'dispatches.provider.media'];

    /**
     * What a craftsman's view of one shows.
     *
     * @var list<string>
     */
    public const array JOB = ['booking.trade', 'booking.media'];
}
