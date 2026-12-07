<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\RealEstate;

use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use App\Http\Resources\V1\Favorites\FavoriteMark;
use App\Http\Resources\V1\Geography\LocationFields;
use App\Http\Resources\V1\Identity\PublicProfileFields;
use App\Http\Resources\V1\Media\MediaResource;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A property as residents see it. The location is rounded to 3 decimals (about 100 m): the exact
 * point of someone's home is for its owner and admins only (DECISIONS 109). A brokered property's
 * advertiser is the platform: nothing here names or reaches its owner (invariant 2).
 *
 * @property Property $resource
 */
final class PropertyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user('sanctum');

        return self::fields($this->resource, $this->resource->isOwnedBy($viewer instanceof User ? $viewer : null));
    }

    /**
     * @return array<string, mixed>
     */
    public static function fields(Property $property, bool $exactLocation): array
    {
        $price = $property->price;

        return [
            'id' => $property->id,
            'is_favorite' => FavoriteMark::of($property),
            'purpose' => $property->purpose->value,
            'type' => $property->type->value,
            'title' => $property->title,
            'description' => $property->description,
            // Both columns are required: the null checks only satisfy the casts' nullable types.
            'price' => $price instanceof Money ? ['amount' => (string) $price->getAmount(), 'currency' => $price->getCurrency()->getCurrencyCode()] : null,
            'rent_period' => $property->rent_period?->value,
            'area_m2' => $property->area_m2,
            'bedrooms' => $property->bedrooms,
            'bathrooms' => $property->bathrooms,
            'floor' => $property->floor,
            'furnished' => $property->furnished,
            'finishing' => $property->finishing?->value,
            'district' => ['id' => $property->district_id, 'name' => $property->district?->name],
            'address_note' => $property->address_note,
            'location' => LocationFields::of($property->location, $exactLocation),
            'brokered' => $property->brokered,
            'views_count' => $property->views_count,
            'published_at' => $property->published_at?->toIso8601ZuluString(),
            'photos' => MediaResource::listOf($property, Property::PHOTOS),
            'advertiser' => self::advertiser($property),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function advertiser(Property $property): array
    {
        $owner = $property->user;

        if ($property->brokered || ! $owner instanceof User) {
            return [
                'is_platform' => true,
                'name' => (string) __('real_estate.platform_name'),
                'avatar_url' => null,
                'member_since' => null,
                'has_confirmed_phone' => true,
            ];
        }

        return ['is_platform' => false, ...PublicProfileFields::of($owner)];
    }
}
