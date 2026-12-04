<?php

declare(strict_types=1);

namespace App\Http\Validation;

use Brick\Money\Money;

/**
 * Rules and conversions every content domain's requests share. Prices arrive in pounds, up to two
 * decimals, and become Money without a float (invariant 3).
 */
final class SharedRules
{
    public const string CURRENCY = 'EGP';

    /** Query strings carry text: true and false are accepted as words as well as 1 and 0. */
    public const array BOOLEANS = ['true', 'false', '1', '0'];

    /** A bigint of piasters holds far more; this is a typo guard: a trillion pounds. */
    private const int MAX_PRICE_POUNDS = 999_999_999_999;

    /**
     * @return list<string>
     */
    public static function pounds(): array
    {
        return ['decimal:0,2', 'min:1', 'max:'.self::MAX_PRICE_POUNDS];
    }

    public static function money(mixed $pounds): Money
    {
        return Money::of(is_numeric($pounds) ? (string) $pounds : '0', self::CURRENCY);
    }

    /**
     * @return list<string>
     */
    public static function latitude(): array
    {
        return ['numeric', 'between:-90,90'];
    }

    /**
     * @return list<string>
     */
    public static function longitude(): array
    {
        return ['numeric', 'between:-180,180'];
    }

    /**
     * A translation group's attribute names, for validation messages.
     *
     * @return array<string, string>
     */
    public static function attributeNames(string $key): array
    {
        $names = __($key);
        $attributes = [];

        foreach (is_array($names) ? $names : [] as $name => $label) {
            if (is_string($name) && is_string($label)) {
                $attributes[$name] = $label;
            }
        }

        return $attributes;
    }

    /**
     * The strings of a validated list (ids, enum values), in order.
     *
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    public static function strings(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }
}
