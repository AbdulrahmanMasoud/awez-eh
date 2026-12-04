<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Services;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The options for finding a craftsman or writing a profile: trades, price units, districts and limits.
 *
 * @property array<string, mixed> $resource
 */
final class ServicesOptionsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
