<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Puts a place's items in the order given. Ids of other places are ignored; items left out keep
 * their order among themselves, after the ones given.
 */
final readonly class ReorderPlaceItems
{
    public function __construct(private ContentStatusMachine $machine) {}

    /**
     * @param  list<string>  $itemIds
     * @return Collection<int, PlaceItem>
     */
    public function handle(Place $place, User $by, array $itemIds): Collection
    {
        DB::transaction(function () use ($place, $by, $itemIds): void {
            $locked = Place::query()->whereKey($place->id)->lockForUpdate()->sole();

            if (! $this->machine->isEditable($locked->status)) {
                throw new NotEditable;
            }

            $current = array_values(array_filter($locked->items()->pluck('id')->all(), is_string(...)));
            $given = array_values(array_intersect(array_unique($itemIds), $current));
            $order = [...$given, ...array_values(array_diff($current, $given))];

            foreach ($order as $position => $id) {
                PlaceItem::query()->whereKey($id)->update(['sort_order' => $position + 1]);
            }

            PlaceLog::byAdmin(PlaceLog::ITEMS_REORDERED, $locked, $by);
        });

        return $place->items()->with('media')->get();
    }
}
