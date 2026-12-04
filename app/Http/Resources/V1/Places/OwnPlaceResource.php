<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Places;

use App\Domains\Places\Models\Place;
use App\Http\Resources\V1\Moderation\OwnerStatusFields;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A place as its owner sees it: everything residents see, with its status, why it was rejected
 * and what they may do next (OwnerStatusFields).
 *
 * @property Place $resource
 */
final class OwnPlaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...PlaceResource::fields($this->resource, CarbonImmutable::now()),
            ...OwnerStatusFields::of($this->resource),
        ];
    }
}
