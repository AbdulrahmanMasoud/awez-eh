<?php

declare(strict_types=1);

namespace App\Domains\Favorites\Actions;

use App\Domains\Favorites\Support\FavoritesOf;
use App\Domains\Identity\Models\User;

/**
 * A resident removes something from their saved items, whatever became of it since. Removing
 * what is not saved changes nothing.
 */
final readonly class RemoveFavorite
{
    public function __construct(private FavoritesOf $favoritesOf) {}

    public function handle(User $user, string $type, string $id): void
    {
        $user->favorites()->where('favoritable_type', $type)->where('favoritable_id', $id)->delete();
        $this->favoritesOf->forget($user);
    }
}
