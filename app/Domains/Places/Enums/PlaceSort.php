<?php

declare(strict_types=1);

namespace App\Domains\Places\Enums;

/**
 * The orders of GET /api/v1/places.
 */
enum PlaceSort: string
{
    /** The best match of `q` first; needs `q`, and is the order when `q` is sent without a sort. */
    case Relevance = 'relevance';
    case Newest = 'newest';
    case Nearest = 'nearest';
    case Name = 'name';
}
