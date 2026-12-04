<?php

declare(strict_types=1);

namespace App\Domains\Places\Enums;

/**
 * The orders of GET /api/v1/places.
 */
enum PlaceSort: string
{
    case Newest = 'newest';
    case Nearest = 'nearest';
    case Name = 'name';
}
