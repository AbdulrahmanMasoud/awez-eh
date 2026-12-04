<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Support\PlaceRelations;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\CursorPaginator;

/**
 * An owner's own places in every status, newest first.
 */
final readonly class ListOwnPlaces
{
    /**
     * @return CursorPaginator<int, Place>
     */
    public function handle(User $owner, CarbonImmutable $now): CursorPaginator
    {
        return $owner->places()
            ->with(PlaceRelations::listed($now))
            ->orderByDesc('id')
            ->cursorPaginate(ListPlaces::PAGE_SIZE);
    }
}
