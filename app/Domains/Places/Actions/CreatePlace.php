<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AttachUploads;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Data\NewPlace;
use App\Domains\Places\Models\Place;
use Illuminate\Support\Facades\DB;

/**
 * An advertiser adds their own place, with its logo, cover and photos (their uploads) and its
 * week of hours, as a draft or straight to review. It is public only once a moderator approves
 * it (invariant 9). Needs a confirmed phone number: it is how the team reaches the owner.
 */
final readonly class CreatePlace
{
    public function __construct(
        private AttachUploads $attachUploads,
        private ChangePlaceStatus $changePlaceStatus,
        private SetOpeningHours $setOpeningHours,
    ) {}

    public function handle(User $owner, NewPlace $data): Place
    {
        if ($owner->needsPhone()) {
            throw new PhoneRequired;
        }

        return DB::transaction(function () use ($owner, $data): Place {
            $place = new Place($data->attributes());
            $place->forceFill([
                'user_id' => $owner->id,
                'city_id' => District::query()->whereKey($data->districtId)->value('city_id'),
                'status' => ContentStatus::Draft,
            ])->save();

            $this->setOpeningHours->handle($place, $owner, $data->hours);
            $this->attachUploads->handle($place, Place::LOGO, $owner, $data->logo === null ? [] : [$data->logo]);
            $this->attachUploads->handle($place, Place::COVER, $owner, $data->cover === null ? [] : [$data->cover]);
            $this->attachUploads->handle($place, Place::PHOTOS, $owner, $data->photos);

            return $data->submit
                ? $this->changePlaceStatus->handle($place, ContentAction::Submit, $owner)
                : $place->refresh();
        });
    }
}
