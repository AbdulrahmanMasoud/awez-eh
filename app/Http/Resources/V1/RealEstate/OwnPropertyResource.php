<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\RealEstate;

use App\Domains\RealEstate\Models\Property;
use App\Http\Resources\V1\Moderation\OwnerStatusFields;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A property as its owner sees it: everything residents see, with the exact location, its status,
 * why it was rejected, and what the owner may do next (OwnerStatusFields).
 *
 * @property Property $resource
 */
final class OwnPropertyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...PropertyResource::fields($this->resource, exactLocation: true),
            ...OwnerStatusFields::of($this->resource),
        ];
    }
}
