<?php

declare(strict_types=1);

namespace App\Domains\Places\Support;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the API reads beside a place to show it, eager-loaded in one place: pictures, district,
 * category, the week's hours and the offers running now; a place's own page adds its items.
 */
final class PlaceRelations
{
    /**
     * A row of a list.
     *
     * @return array<int|string, string|Closure>
     */
    public static function listed(CarbonInterface $now): array
    {
        return [
            'media',
            'district',
            'category.parent',
            'openingHours',
            'offers' => fn (HasMany $offers): HasMany => $offers->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->orderBy('ends_at')->orderBy('id')->with('media'),
        ];
    }

    /**
     * A place's own page.
     *
     * @return array<int|string, string|Closure>
     */
    public static function shown(CarbonInterface $now): array
    {
        return [...self::listed($now), 'items.media'];
    }
}
