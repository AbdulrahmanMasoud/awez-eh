<?php

declare(strict_types=1);

namespace App\Domains\Favorites\Actions;

use App\Domains\Favorites\Exceptions\TooManyFavorites;
use App\Domains\Favorites\Models\Favorite;
use App\Domains\Favorites\Support\FavoriteKinds;
use App\Domains\Favorites\Support\FavoritesOf;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;

/**
 * A resident saves a published property, craftsman, place or used item. Saving twice changes
 * nothing (a unique key per account and item). What is not public cannot be saved: it answers
 * as missing.
 */
final readonly class AddFavorite
{
    public function __construct(private FavoritesOf $favoritesOf) {}

    public function handle(User $user, string $type, string $id): Favorite
    {
        $item = FavoriteKinds::find($type, $id);

        if (! $item instanceof Model || ! $item->contentState()->status->isPublic()) {
            throw new ModelNotFoundException;
        }

        $saved = $user->favorites()->where('favoritable_type', $type)->where('favoritable_id', $id)->first();

        if ($saved instanceof Favorite) {
            return $saved;
        }

        $limit = Config::integer('awez.favorites.per_account');

        if ($user->favorites()->count() >= $limit) {
            throw new TooManyFavorites($limit);
        }

        Favorite::query()->toBase()->insertOrIgnore([
            'id' => new Favorite()->newUniqueId(),
            'user_id' => $user->id,
            'favoritable_type' => $type,
            'favoritable_id' => $id,
            'created_at' => $now = Date::now(),
            'updated_at' => $now,
        ]);

        $this->favoritesOf->forget($user);

        return $user->favorites()->where('favoritable_type', $type)->where('favoritable_id', $id)->firstOrFail();
    }
}
