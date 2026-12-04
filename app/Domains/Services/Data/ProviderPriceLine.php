<?php

declare(strict_types=1);

namespace App\Domains\Services\Data;

use App\Domains\Services\Enums\PriceUnit;
use Brick\Money\Money;
use Spatie\LaravelData\Data;

/**
 * One line of a craftsman's price list: "from" a price, a range, or no price at all ("after the
 * visit"), per visit, hour, job or square metre.
 */
final class ProviderPriceLine extends Data
{
    public function __construct(
        public readonly string $label,
        public readonly ?Money $priceFrom,
        public readonly ?Money $priceTo,
        public readonly PriceUnit $unit,
    ) {}

    /**
     * What makes two lines the same line: the label, both amounts in piasters, and the unit.
     *
     * @return array{string, int|null, int|null, string}
     */
    public function signature(): array
    {
        return [
            $this->label,
            $this->priceFrom?->getMinorAmount()->toInt(),
            $this->priceTo?->getMinorAmount()->toInt(),
            $this->unit->value,
        ];
    }
}
