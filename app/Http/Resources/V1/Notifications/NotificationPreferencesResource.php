<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Notifications;

use App\Domains\Identity\Models\User;
use App\Domains\Notifications\Support\NotificationPreferences;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An account's own notification preferences: for each group, whether its push is on.
 *
 * @property User $resource
 */
final class NotificationPreferencesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['push' => resolve(NotificationPreferences::class)->push($this->resource)];
    }
}
