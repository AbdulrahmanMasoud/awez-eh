<?php

declare(strict_types=1);

namespace App\Domains\Marketplace\Enums;

/**
 * How the public list is ordered. Each one ends on the id, so cursor pagination is stable.
 */
enum UsedItemSort: string
{
    /** The best match of `q` first; needs `q`, and is the order when `q` is sent without a sort. */
    case Relevance = 'relevance';
    case Newest = 'newest';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
    /** Needs a location to measure from; items without a pin are left out. */
    case Nearest = 'nearest';
}
