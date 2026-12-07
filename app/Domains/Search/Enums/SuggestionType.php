<?php

declare(strict_types=1);

namespace App\Domains\Search\Enums;

/**
 * What a suggestion names: a craft, a kind of place, a district, or a published place or craftsman by its name.
 * Text residents typed is never offered to others (DECISIONS 156).
 */
enum SuggestionType: string
{
    case Trade = 'trade';
    case PlaceCategory = 'place_category';
    case District = 'district';
    case Place = 'place';
    case Provider = 'provider';
}
