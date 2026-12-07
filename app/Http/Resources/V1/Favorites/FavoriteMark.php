<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Favorites;

use App\Domains\Favorites\Support\FavoritesOf;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * `is_favorite` for a property, a craftsman, a place or a used item: whether the caller saved it.
 * False for a guest. Asked for every row of a list, answered from one query per kind per request
 * (FavoritesOf).
 */
final class FavoriteMark
{
    public static function of(Model $item): bool
    {
        // Public routes carry no auth middleware, so the guard is named.
        $viewer = Auth::guard('sanctum')->user();

        return app(FavoritesOf::class)->has($viewer instanceof User ? $viewer : null, $item);
    }
}
