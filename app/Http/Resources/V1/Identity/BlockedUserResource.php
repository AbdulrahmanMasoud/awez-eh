<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Identity;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An account the resident blocked: its id (to lift the block), its name and picture, and since
 * when.
 *
 * @property UserBlock $resource
 */
final class BlockedUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $blocked = $this->resource->blocked;

        return [
            'user_id' => $this->resource->blocked_id,
            'name' => $blocked?->name,
            'avatar_url' => $blocked instanceof User ? PublicProfileFields::avatarUrl($blocked) : null,
            'blocked_at' => $this->resource->created_at?->toIso8601ZuluString(),
        ];
    }
}
