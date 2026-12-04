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
 * Adds an offer to a place. Offers are not reviewed (reports handle abuse). A place may have only
 * so many offers that have not ended, running or still to start (PlaceSettings); the place is
 * locked, so two requests at once cannot pass the limit.
 */
final readonly class CreatePlaceOffer
{
    public function __construct(
        private ContentStatusMachine $machine,
        private PlaceSettings $settings,
        private SetPlacePicture $setPlacePicture,
    ) {}

    public function handle(Place $place, User $by, PlaceOfferData $data): PlaceOffer
    {
        return DB::transaction(function () use ($place, $by, $data): PlaceOffer {
            $locked = Place::query()->whereKey($place->id)->lockForUpdate()->sole();

            if (! $this->machine->isEditable($locked->status)) {
                throw new NotEditable;
            }

            $limit = $this->settings->active_offers_per_place;

            if ($locked->offers()->notEndedAt(Date::now())->count() >= $limit) {
                throw new TooManyActiveOffers($limit);
            }

            $offer = $locked->offers()->create($data->attributes());

            $this->setPlacePicture->handle($offer, PlaceOffer::PHOTO, $by, $data->photo);
            PlaceLog::byAdmin(PlaceLog::OFFER_CREATED, $locked, $by, after: ['offer' => $offer->id]);

            return $offer->refresh();
        });
    }
}
