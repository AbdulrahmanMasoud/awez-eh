<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Places;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The options of places as ShowPlacesOptions builds them.
 *
 * @property array<string, mixed> $resource
 */
final class PlacesOptionsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
