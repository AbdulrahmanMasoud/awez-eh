<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Models\PlaceClaim;
use Illuminate\Contracts\Pagination\CursorPaginator;

/**
 * A resident's own claims of places, newest first, each with where it stands.
 */
final readonly class ListOwnPlaceClaims
{
    /**
     * @return CursorPaginator<int, PlaceClaim>
     */
    public function handle(User $claimant): CursorPaginator
    {
        return $claimant->placeClaims()
            ->with('place')
            ->orderByDesc('id')
            ->cursorPaginate(ListPlaces::PAGE_SIZE);
    }
}
