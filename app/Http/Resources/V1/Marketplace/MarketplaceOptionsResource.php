<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The marketplace's options as ShowMarketplaceOptions builds them.
 *
 * @property array<string, mixed> $resource
 */
final class MarketplaceOptionsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
