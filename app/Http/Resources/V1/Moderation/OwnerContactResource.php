<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Moderation;

use App\Domains\Moderation\Data\OwnerContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * How to reach the owner of published content the platform does not broker: the number and a
 * WhatsApp link.
 *
 * @property OwnerContact $resource
 */
final class OwnerContactResource extends JsonResource
{
    /**
     * @return array<string, string>
     */
    public function toArray(Request $request): array
    {
        return [
            'phone' => $this->resource->phone->e164(),
            'whatsapp_url' => $this->resource->whatsappUrl(),
        ];
    }
}
