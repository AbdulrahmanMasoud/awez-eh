<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Marketplace;

use App\Domains\Marketplace\Models\UsedItem;
use App\Http\Resources\V1\Moderation\OwnerStatusFields;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A used item as its seller sees it: everything residents see, with the exact pin, its status,
 * why it was rejected, and what the seller may do next (OwnerStatusFields).
 *
 * @property UsedItem $resource
 */
final class OwnUsedItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...UsedItemResource::fields($this->resource, exactLocation: true),
            ...OwnerStatusFields::of($this->resource),
        ];
    }
}
