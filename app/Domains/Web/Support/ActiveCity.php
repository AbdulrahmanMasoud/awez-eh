<?php

declare(strict_types=1);

namespace App\Domains\Web\Support;

use App\Domains\Geography\Models\City;

/**
 * The city the app serves: the first version covers one (Sadat City). With several active
 * cities the oldest is the one the public pages speak of, until the pages learn about cities.
 */
final class ActiveCity
{
    public static function find(): ?City
    {
        return City::query()->where('is_active', true)->oldest()->orderBy('id')->first();
    }
}
