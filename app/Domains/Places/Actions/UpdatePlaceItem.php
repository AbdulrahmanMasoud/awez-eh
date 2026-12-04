<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Places\Data\PlaceItemData;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\DB;

/**
 * Changes an item: only the fields sent. Not reviewed.
 */
final readonly class UpdatePlaceItem
{
    public function __construct(
        private ContentStatusMachine $machine,
        private SetPlacePicture $setPlacePicture,
    ) {}

    public function handle(PlaceItem $item, User $by, PlaceItemData $data): PlaceItem
    {
        DB::transaction(function () use ($item, $by, $data): void {
            $place = Place::query()->whereKey($item->place_id)->lockForUpdate()->sole();

            if (! $this->machine->isEditable($place->status)) {
                throw new NotEditable;
            }

            $item->fill($data->attributes())->save();
            $this->setPlacePicture->handle($item, PlaceItem::PHOTO, $by, $data->photo);
            PlaceLog::byAdmin(PlaceLog::ITEM_UPDATED, $place, $by, after: ['item' => $item->id]);
        });

        return $item->refresh();
    }
}
