<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Favorites;

use App\Domains\Favorites\Models\Favorite;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use App\Http\Resources\V1\Marketplace\UsedItemResource;
use App\Http\Resources\V1\Places\PlaceResource;
use App\Http\Resources\V1\RealEstate\PropertyResource;
use App\Http\Resources\V1\Services\ProviderResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Something the caller saved. While it is public, `available` is true and `item` is what its
 * public list shows. Once it is not (sold, rented, paused, taken down, deleted), `available` is
 * false and `item` is null: the app shows the line greyed with `title`, and offers to remove it.
 *
 * @property Favorite $resource
 */
final class FavoriteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = $this->resource->favoritable;
        $available = $item instanceof ModeratedContent && $item->contentState()->status->isPublic();

        return [
            'type' => $this->resource->favoritable_type,
            'id' => $this->resource->favoritable_id,
            'title' => match (true) {
                $item instanceof Property, $item instanceof UsedItem => $item->title,
                $item instanceof Provider => $item->display_name,
                $item instanceof Place => $item->name,
                default => null,
            },
            'available' => $available,
            'item' => $available ? match (true) {
                $item instanceof Property => PropertyResource::fields($item, exactLocation: false),
                $item instanceof Provider => ProviderResource::fields($item, exactLocation: false),
                $item instanceof Place => PlaceResource::fields($item, CarbonImmutable::now()),
                $item instanceof UsedItem => UsedItemResource::fields($item, exactLocation: false),
                default => null,
            } : null,
            'saved_at' => $this->resource->created_at?->toIso8601ZuluString(),
        ];
    }
}
