<?php

declare(strict_types=1);

namespace App\Domains\Search\Enums;

/**
 * What a suggestion names: a craft, a kind of place, a district, or a term people search often.
 */
enum SuggestionType: string
{
    case Trade = 'trade';
    case PlaceCategory = 'place_category';
    case District = 'district';
    case Term = 'term';
}
