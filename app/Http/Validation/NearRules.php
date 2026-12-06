<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Support\Geo\Point;
use Illuminate\Http\Request;

/**
 * "Near me" in a public list's query, the same for every kind: `lat` and `lng` together, with
 * `radius_m` from 100 m to 20 km, 5 km when left out; the sort `nearest` needs them (DECISIONS 107).
 */
final class NearRules
{
    /** Without one, "near" means within 5 km. */
    public const int DEFAULT_RADIUS_METERS = 5_000;

    public const int MAX_RADIUS_METERS = 20_000;

    public const int MIN_RADIUS_METERS = 100;

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'lat' => ['nullable', 'required_with:lng', 'required_if:sort,nearest', ...SharedRules::latitude()],
            'lng' => ['nullable', 'required_with:lat', 'required_if:sort,nearest', ...SharedRules::longitude()],
            'radius_m' => ['nullable', 'integer', 'min:'.self::MIN_RADIUS_METERS, 'max:'.self::MAX_RADIUS_METERS],
        ];
    }

    /**
     * The three parameters in the API docs.
     *
     * @param  string  $what  The plural of what the list holds: "properties", "places", ...
     * @return array<string, array<string, mixed>>
     */
    public static function queryParameters(string $what): array
    {
        return [
            'lat' => ['description' => "With `lng`: only {$what} within `radius_m` of this point.", 'example' => 30.3705],
            'lng' => ['description' => 'With `lat`.', 'example' => 30.5085],
            'radius_m' => ['description' => 'Metres, 100 to 20,000; 5,000 by default.', 'example' => 3000],
        ];
    }

    /** The point to measure from, when the query has one. */
    public static function point(Request $request): ?Point
    {
        return $request->filled('lat') ? new Point($request->float('lat'), $request->float('lng')) : null;
    }

    /** The radius asked for, or the default; null without a point. */
    public static function radius(Request $request): ?int
    {
        if (! $request->filled('lat')) {
            return null;
        }

        return $request->filled('radius_m') ? $request->integer('radius_m') : self::DEFAULT_RADIUS_METERS;
    }
}
