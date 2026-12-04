<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\DB;

/**
 * Removes an item from a place, with its photo and the photo's files.
 */
final readonly class DeletePlaceItem
{
    public function __construct(private ContentStatusMachine $machine) {}

    public function handle(PlaceItem $item, User $by): void
    {
        DB::transaction(function () use ($item, $by): void {
            $place = Place::query()->whereKey($item->place_id)->lockForUpdate()->sole();

            // A closed place is history, as for adding and changing.
            if (! $this->machine->isEditable($place->status)) {
                throw new NotEditable;
            }

            // Medialibrary deletes the item's photo with it.
            $item->delete();
            PlaceLog::byAdmin(PlaceLog::ITEM_DELETED, $place, $by, after: ['item' => $item->id]);
        });
    }
}
