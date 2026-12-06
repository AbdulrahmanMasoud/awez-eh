<?php

declare(strict_types=1);

namespace App\Domains\RealEstate\Actions;

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AttachUploads;
use App\Domains\Moderation\Actions\EnforceListingLimits;
use App\Domains\Moderation\Enums\ContentAction;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\RealEstate\Data\NewProperty;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Settings\RealEstateSettings;
use Illuminate\Support\Facades\DB;

/**
 * A resident lists a property: with its photos from their uploads, as a draft or straight to review.
 * Within the account's limits (RealEstateSettings), which EnforceListingLimits counts under a lock
 * on the account.
 */
final readonly class CreateProperty
{
    public function __construct(
        private AttachUploads $attachUploads,
        private ChangePropertyStatus $changePropertyStatus,
        private EnforceListingLimits $enforceListingLimits,
        private RealEstateSettings $settings,
    ) {}

    public function handle(User $owner, NewProperty $data): Property
    {
        if ($owner->needsPhone()) {
            throw new PhoneRequired;
        }

        return DB::transaction(function () use ($owner, $data): Property {
            $this->enforceListingLimits->handle($owner, Property::class, $this->settings->active_listings_per_account, $this->settings->new_listings_per_day);

            $property = new Property($data->attributes());
            $property->forceFill([
                'user_id' => $owner->id,
                'city_id' => District::query()->whereKey($data->districtId)->value('city_id'),
                'status' => ContentStatus::Draft,
            ])->save();

            $this->attachUploads->handle($property, Property::PHOTOS, $owner, $data->photos);

            return $data->submit
                ? $this->changePropertyStatus->handle($property, ContentAction::Submit, $owner)
                : $property->refresh();
        });
    }
}
