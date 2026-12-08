<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Identity;

use App\Domains\Identity\Models\PhoneVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpFoundation\Response;

/**
 * A WhatsApp sign-in still waiting for the resident's message: poll again until `expires_at`.
 *
 * @property PhoneVerification $resource
 */
final class PhoneSignInPendingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => 'pending',
            'expires_at' => $this->resource->expires_at->toIso8601ZuluString(),
        ];
    }

    #[\Override]
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode(Response::HTTP_ACCEPTED);
    }
}
