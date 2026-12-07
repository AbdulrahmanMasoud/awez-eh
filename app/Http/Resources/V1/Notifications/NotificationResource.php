<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Notifications;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A notification as the app lists it. `data` is what its kind carries (the ids, a reason).
 *
 * @property DatabaseNotification $resource
 */
final class NotificationResource extends JsonResource
{
    private const array SHOWN_APART = ['type', 'title', 'body', 'group', 'route'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $notification = $this->resource;
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'type' => $data['type'] ?? null,
            'group' => $data['group'] ?? null,
            'title' => $data['title'] ?? null,
            'body' => $data['body'] ?? null,
            'route' => $data['route'] ?? null,
            'data' => (object) array_diff_key($data, array_flip(self::SHOWN_APART)),
            'read_at' => $notification->read_at?->toIso8601ZuluString(),
            'created_at' => $notification->created_at?->toIso8601ZuluString(),
        ];
    }
}
