<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceOffer;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\DB;

/**
 * Removes an offer from a place, with its photo and the photo's files.
 */
final readonly class DeletePlaceOffer
{
    public function __construct(private ContentStatusMachine $machine) {}

    public function handle(PlaceOffer $offer, User $by): void
    {
        DB::transaction(function () use ($offer, $by): void {
            $place = Place::query()->whereKey($offer->place_id)->lockForUpdate()->sole();

            // A closed place is history, as for adding and changing.
            if (! $this->machine->isEditable($place->status)) {
                throw new NotEditable;
            }

            // Medialibrary deletes the offer's photo with it.
            $offer->delete();
            PlaceLog::byAdmin(PlaceLog::OFFER_DELETED, $place, $by, after: ['offer' => $offer->id]);
        });
    }
}
