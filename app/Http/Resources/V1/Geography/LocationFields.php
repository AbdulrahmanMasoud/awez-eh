<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Geography;

use App\Support\Geo\Point;

/**
 * A location in an API answer. The exact point of a home or of where a craftsman works from is for
 * its owner and admins only: everyone else gets it rounded to 3 decimals, about 100 m, marked
 * `exact: false` (DECISIONS 109).
 */
final class LocationFields
{
    /** Decimals of a public location: 0.001° is about 111 m of latitude. */
    public const int PUBLIC_DECIMALS = 3;

    /**
     * @return array{lat: float, lng: float, exact: bool}|null
     */
    public static function of(?Point $location, bool $exact): ?array
    {
        if (! $location instanceof Point) {
            return null;
        }

        $shown = $exact ? $location : $location->rounded(self::PUBLIC_DECIMALS);

        return ['lat' => $shown->latitude, 'lng' => $shown->longitude, 'exact' => $exact];
    }
}
