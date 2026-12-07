<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Notifications;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * How many of the account's notifications are still unread.
 *
 * @property int $resource
 */
final class UnreadNotificationsResource extends JsonResource
{
    /**
     * @return array<string, int>
     */
    public function toArray(Request $request): array
    {
        return ['unread' => $this->resource];
    }
}
