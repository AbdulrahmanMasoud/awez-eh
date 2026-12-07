<?php

declare(strict_types=1);

namespace App\Domains\Favorites\Support;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether an account saved an item, for the `is_favorite` of lists and pages. One instance
 * serves one request (bound `scoped`): it reads the account's saved ids of a kind once, the
 * first time that kind is asked about, so a page of twenty rows costs one query, not twenty.
 * An account saves at most `awez.favorites.per_account` items, so the list stays small.
 */
final class FavoritesOf
{
    /** @var array<string, array<string, array<string, true>>> By account, then by kind. */
    private array $saved = [];

    public function has(?User $user, Model $item): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        $type = $item->getMorphClass();
        $this->saved[$user->id][$type] ??= $this->read($user, $type);

        $id = $item->getKey();

        return is_string($id) && isset($this->saved[$user->id][$type][$id]);
    }

    /** What was read is no longer true: the account saved or removed something. */
    public function forget(User $user): void
    {
        unset($this->saved[$user->id]);
    }

    /**
     * @return array<string, true>
     */
    private function read(User $user, string $type): array
    {
        $ids = [];

        foreach ($user->favorites()->where('favoritable_type', $type)->toBase()->pluck('favoritable_id') as $id) {
            if (is_string($id)) {
                $ids[$id] = true;
            }
        }

        return $ids;
    }
}
