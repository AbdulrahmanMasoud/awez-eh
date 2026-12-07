<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Moderation;

use App\Domains\Moderation\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resident's own report: what it names, why, and where it stands. `status` is `open` until a
 * moderator looks, then `resolved` (they agreed and acted) or `dismissed` (they found nothing
 * wrong). What was done to the other side is never said.
 *
 * @property Report $resource
 */
final class ReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'type' => $this->resource->reportable_type,
            'reported_id' => $this->resource->reportable_id,
            'reason' => $this->resource->reason->value,
            'note' => $this->resource->note,
            'status' => $this->resource->status->value,
            'created_at' => $this->resource->created_at?->toIso8601ZuluString(),
            'decided_at' => $this->resource->resolved_at?->toIso8601ZuluString(),
        ];
    }
}
