<?php

declare(strict_types=1);

namespace App\Domains\Requests\Data;

use App\Domains\Requests\Enums\RequestArea;
use App\Support\Geo\Point;
use Brick\Money\Money;
use Spatie\LaravelData\Data;

/**
 * A request a resident writes through POST /api/v1/requests, built from the validated request.
 * Its owner, its status, its expiry and its counts are never here.
 */
final class NewRequest extends Data
{
    /**
     * @param  list<string>  $photos  Pending upload ids, in the order the resident chose.
     */
    public function __construct(
        public readonly RequestArea $area,
        public readonly ?string $tradeId,
        public readonly ?string $placeCategoryId,
        public readonly string $body,
        public readonly ?Money $budget,
        public readonly ?string $districtId,
        public readonly ?Point $location,
        public readonly array $photos,
    ) {}
}
