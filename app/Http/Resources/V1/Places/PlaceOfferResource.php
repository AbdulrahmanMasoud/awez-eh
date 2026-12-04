<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Places;

use App\Domains\Media\Models\Media;
use App\Domains\Places\Models\PlaceOffer;
use App\Http\Resources\V1\Media\MediaResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A place's offer and when it runs (UTC).
 *
 * @property PlaceOffer $resource
 */
final class PlaceOfferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return self::fields($this->resource);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fields(PlaceOffer $offer): array
    {
        $photo = $offer->getFirstMedia(PlaceOffer::PHOTO);

        return [
            'id' => $offer->id,
            'title' => $offer->title,
            'description' => $offer->description,
            'starts_at' => $offer->starts_at->toIso8601ZuluString(),
            'ends_at' => $offer->ends_at->toIso8601ZuluString(),
            'photo' => $photo instanceof Media ? MediaResource::fields($photo) : null,
        ];
    }
}
