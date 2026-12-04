<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Exceptions\NotEditable;
use App\Domains\Moderation\Support\ContentStatusMachine;
use App\Domains\Places\Data\PlaceOfferData;
use App\Domains\Places\Exceptions\TooManyActiveOffers;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceOffer;
use App\Domains\Places\Settings\PlaceSettings;
use App\Domains\Places\Support\PlaceLog;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Changes an offer: only the fields sent. An ended offer brought back (a later end) counts
 * toward the place's limit again.
 */
final readonly class UpdatePlaceOffer
{
    public function __construct(
        private ContentStatusMachine $machine,
        private PlaceSettings $settings,
        private SetPlacePicture $setPlacePicture,
    ) {}

    public function handle(PlaceOffer $offer, User $by, PlaceOfferData $data): PlaceOffer
    {
        DB::transaction(function () use ($offer, $by, $data): void {
            $place = Place::query()->whereKey($offer->place_id)->lockForUpdate()->sole();

            if (! $this->machine->isEditable($place->status)) {
                throw new NotEditable;
            }

            $now = Date::now();
            $wasOver = $offer->ends_at <= $now;
            $offer->fill($data->attributes());
            $limit = $this->settings->active_offers_per_place;

            if ($wasOver && $offer->ends_at > $now && $place->offers()->notEndedAt($now)->count() >= $limit) {
                throw new TooManyActiveOffers($limit);
            }

            $offer->save();
            $this->setPlacePicture->handle($offer, PlaceOffer::PHOTO, $by, $data->photo);
            PlaceLog::byAdmin(PlaceLog::OFFER_UPDATED, $place, $by, after: ['offer' => $offer->id]);
        });

        return $offer->refresh();
    }
}
