<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Places\Data\PlaceItemData;
use App\Domains\Places\Exceptions\TooManyItems;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\DB;

/**
 * Adds an item to a place's menu or shelf, last in the owner's order. Items are not reviewed
 * (reports handle abuse): a published place stays public. The place is locked, so two requests
 * at once cannot pass its limit.
 */
final readonly class CreatePlaceItem
{
    public function __construct(
        private ContentStatusMachine $machine,
        private SetPlacePicture $setPlacePicture,
    ) {}

    public function handle(Place $place, User $by, PlaceItemData $data): PlaceItem
    {
        return DB::transaction(function () use ($place, $by, $data): PlaceItem {
            $locked = Place::query()->whereKey($place->id)->lockForUpdate()->sole();

            if (! $this->machine->isEditable($locked->status)) {
                throw new NotEditable;
            }

            if ($locked->items()->count() >= Place::MAX_ITEMS) {
                throw new TooManyItems(Place::MAX_ITEMS);
            }

            $last = $locked->items()->max('sort_order');

            $item = $locked->items()->create([
                ...$data->attributes(),
                'sort_order' => (is_numeric($last) ? (int) $last : 0) + 1,
            ]);

            $this->setPlacePicture->handle($item, PlaceItem::PHOTO, $by, $data->photo);
            PlaceLog::byAdmin(PlaceLog::ITEM_CREATED, $locked, $by, after: ['item' => $item->id]);

            return $item->refresh();
        });
    }
}
