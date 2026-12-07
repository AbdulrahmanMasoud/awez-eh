<?php

declare(strict_types=1);

namespace App\Domains\Requests\Data;

use App\Domains\Requests\Enums\RequestArea;
use App\Support\Search\ListSearch;
use Spatie\LaravelData\Data;

/**
 * The filters of the public feed (GET /api/v1/requests/open).
 */
final class OpenRequestFilters extends Data
{
    /**
     * @param  RequestArea|null  $area  One of the public areas; null lists them all.
     */
    public function __construct(
        public readonly ?RequestArea $area,
        public readonly ?string $districtId,
        public readonly ?ListSearch $search,
    ) {}
}
