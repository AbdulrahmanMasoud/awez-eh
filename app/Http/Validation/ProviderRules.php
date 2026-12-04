<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Domains\Services\Data\ProviderPriceLine;
use App\Domains\Services\Enums\PriceUnit;
use App\Domains\Services\Models\Provider;
use Brick\Math\BigDecimal;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;

/**
 * The rules a craftsman's profile shares between create and edit, and the conversions both need.
 */
final class ProviderRules
{
    public const int MAX_PRICES = 20;

    private const int MAX_NAME = 80;

    private const int MAX_BIO = 2000;

    private const int MAX_LABEL = 80;

    private const int MAX_YEARS = 70;

    private const int METERS_PER_KILOMETER = 1000;

    /**
     * @return array<string, list<mixed>>
     */
    public static function fields(): array
    {
        return [
            'display_name' => ['string', 'min:3', 'max:'.self::MAX_NAME],
            'bio' => ['nullable', 'string', 'max:'.self::MAX_BIO],
            'trade_ids' => ['array', 'min:1', 'max:'.Provider::MAX_TRADES],
            'trade_ids.*' => ['uuid', 'distinct', Rule::exists('trades', 'id')->where('is_active', true)],
            'primary_trade_id' => ['uuid', 'in_array:trade_ids.*'],
            'prices' => ['array', 'max:'.self::MAX_PRICES],
            'prices.*' => ['array:label,price_from,price_to,unit'],
            'prices.*.label' => ['required', 'string', 'max:'.self::MAX_LABEL],
            'prices.*.price_from' => ['nullable', ...SharedRules::pounds()],
            'prices.*.price_to' => ['nullable', ...SharedRules::pounds()],
            'prices.*.unit' => ['required', Rule::enum(PriceUnit::class)],
            'district_id' => ['uuid', Rule::exists('districts', 'id')],
            'lat' => SharedRules::latitude(),
            'lng' => SharedRules::longitude(),
            'service_radius_km' => ['integer', 'min:'.self::kilometers(Provider::MIN_SERVICE_RADIUS_METERS), 'max:'.self::kilometers(Provider::MAX_SERVICE_RADIUS_METERS)],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_YEARS],
            'work_photos' => ['array'],
            'work_photos.*' => ['string', 'distinct'],
        ];
    }

    /**
     * A price's range runs upward: checked here, since each line's two amounts are both optional.
     */
    public static function checkPriceRanges(mixed $prices, MessageBag $errors): void
    {
        foreach (is_array($prices) ? $prices : [] as $index => $line) {
            $from = is_array($line) ? ($line['price_from'] ?? null) : null;
            $to = is_array($line) ? ($line['price_to'] ?? null) : null;

            if (is_numeric($from) && is_numeric($to) && BigDecimal::of((string) $to)->isLessThan((string) $from)) {
                $errors->add("prices.{$index}.price_to", (string) __('services.validation.price_range'));
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $prices  The validated `prices`.
     * @return list<ProviderPriceLine>
     */
    public static function priceLines(array $prices): array
    {
        $lines = [];

        foreach ($prices as $line) {
            if (! is_array($line)) {
                continue;
            }

            $from = $line['price_from'] ?? null;
            $to = $line['price_to'] ?? null;

            $lines[] = new ProviderPriceLine(
                label: trim(is_string($line['label'] ?? null) ? $line['label'] : ''),
                priceFrom: $from === null || $from === '' ? null : SharedRules::money($from),
                priceTo: $to === null || $to === '' ? null : SharedRules::money($to),
                unit: PriceUnit::from(is_string($line['unit'] ?? null) ? $line['unit'] : ''),
            );
        }

        return $lines;
    }

    public static function meters(int $kilometers): int
    {
        return $kilometers * self::METERS_PER_KILOMETER;
    }

    /**
     * @return array<string, string>
     */
    public static function attributeNames(): array
    {
        return SharedRules::attributeNames('services.attributes');
    }

    private static function kilometers(int $meters): int
    {
        return intdiv($meters, self::METERS_PER_KILOMETER);
    }
}
