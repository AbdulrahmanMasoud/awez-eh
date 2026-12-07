<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Marketplace;

use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Http\Resources\V1\Favorites\FavoriteMark;
use App\Http\Resources\V1\Geography\LocationFields;
use App\Http\Resources\V1\Identity\PublicProfileFields;
use App\Http\Resources\V1\Media\MediaResource;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A used item as residents see it. Its pin, if it has one, is rounded to 3 decimals (about 100 m):
 * the exact point of someone's home is for its seller and admins only (DECISIONS 109). Of the
 * seller there is a name, a picture, since when, and whether their number is confirmed: never
 * their id, email or number, which comes from POST /used-items/{id}/contact.
 *
 * @property UsedItem $resource
 */
final class UsedItemResource extends JsonResource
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
    public static function fields(UsedItem $item, bool $exactLocation): array
    {
        $price = $item->price;
        $seller = $item->user;
        // Present only when the list was ordered by distance.
        $distance = $item->getAttributes()['distance_m'] ?? null;

        return [
            'id' => $item->id,
            'is_favorite' => FavoriteMark::of($item),
            'category' => $item->category->value,
            'title' => $item->title,
            'description' => $item->description,
            // Both columns are required: the null check only satisfies the cast's nullable type.
            'price' => $price instanceof Money ? ['amount' => (string) $price->getAmount(), 'currency' => $price->getCurrency()->getCurrencyCode()] : null,
            'negotiable' => $item->negotiable,
            'condition' => $item->condition->value,
            'district' => ['id' => $item->district_id, 'name' => $item->district?->name],
            'location' => LocationFields::of($item->location, $exactLocation),
            ...(is_numeric($distance) ? ['distance_m' => (int) $distance] : []),
            'views_count' => $item->views_count,
            'published_at' => $item->published_at?->toIso8601ZuluString(),
            'photos' => MediaResource::listOf($item, UsedItem::PHOTOS),
            'seller' => $seller instanceof User ? PublicProfileFields::of($seller) : null,
        ];
    }
}
