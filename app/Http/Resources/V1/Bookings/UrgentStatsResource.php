<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Bookings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A craftsman's record with urgent requests.
 *
 * @property array{received: int, answered: int, offered: int, accepted: int, average_answer_seconds: int|null} $resource
 */
final class UrgentStatsResource extends JsonResource
{
    /**
     * @return array{received: int, answered: int, offered: int, accepted: int, average_answer_seconds: int|null}
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
