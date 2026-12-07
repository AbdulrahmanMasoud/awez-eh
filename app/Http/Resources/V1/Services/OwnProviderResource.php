<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Services;

use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Services\Models\Provider;
use App\Http\Resources\V1\Moderation\OwnerStatusFields;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A craftsman's profile as they see it themselves: everything residents see, with the exact pin,
 * its status, why it was rejected, what they may do next (OwnerStatusFields), and where their
 * verification stands.
 *
 * @property Provider $resource
 */
final class OwnProviderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $provider = $this->resource;

        return [
            ...ProviderResource::fields($provider, exactLocation: true),
            ...OwnerStatusFields::of($provider),
            // Craftsman mode: taking urgent jobs now, and until when unless renewed.
            'availability' => [
                'available' => $provider->is_available,
                'until' => $provider->is_available
                    ? $provider->available_since?->copy()->addHours(resolve(UrgentSettings::class)->availability_hours)->toIso8601ZuluString()
                    : null,
            ],
            'verification' => [
                'status' => $provider->verification->value,
                'rejection_reason' => $provider->verification_rejection_reason,
                'requested_at' => $provider->verification_requested_at?->toIso8601ZuluString(),
                'decided_at' => $provider->verification_decided_at?->toIso8601ZuluString(),
            ],
        ];
    }
}
