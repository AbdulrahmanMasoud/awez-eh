<?php

declare(strict_types=1);

namespace App\Domains\Favorites\Actions;

use App\Domains\Favorites\Models\Favorite;
use App\Domains\Favorites\Support\FavoriteKinds;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Marketplace\Support\UsedItemRelations;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Support\PlaceRelations;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Support\PropertyRelations;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\ProviderRelations;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * What a resident saved, the latest first, of one kind or of all. Each comes with its item as
 * the public lists show it. An item that is no longer public (sold, paused, taken down) stays in
 * the list, marked unavailable, so the resident understands where it went.
 */
final readonly class ListFavorites
{
    public const int PAGE_SIZE = 20;

    /**
     * @return CursorPaginator<int, Favorite>
     */
    public function handle(User $user, ?string $type, CarbonImmutable $now): CursorPaginator
    {
        return $user->favorites()
            ->when($type !== null, fn ($favorites) => $favorites->where('favoritable_type', $type))
            ->whereIn('favoritable_type', FavoriteKinds::types())
            ->with(['favoritable' => function (MorphTo $item) use ($now): void {
                $item->morphWith([
                    Property::class => PropertyRelations::SHOWN,
                    Provider::class => ProviderRelations::SHOWN,
                    Place::class => PlaceRelations::listed($now),
                    UsedItem::class => UsedItemRelations::SHOWN,
                ]);
            }])
            ->orderByDesc('id')
            ->cursorPaginate(self::PAGE_SIZE);
    }
}
