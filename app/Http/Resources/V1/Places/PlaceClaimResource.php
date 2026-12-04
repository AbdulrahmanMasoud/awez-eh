<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Places;

use App\Domains\Places\Models\PlaceClaim;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resident's claim of a place as they see it: where it stands and, if refused, why. The proof
 * is never shown again: it is private.
 *
 * @property PlaceClaim $resource
 */
final class PlaceClaimResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $claim = $this->resource;

        return [
            'id' => $claim->id,
            'place' => ['id' => $claim->place_id, 'name' => $claim->place?->name],
            'note' => $claim->note,
            'status' => $claim->status->value,
            'rejection_reason' => $claim->rejection_reason,
            'created_at' => $claim->created_at?->toIso8601ZuluString(),
            'decided_at' => $claim->decided_at?->toIso8601ZuluString(),
        ];
    }
}
