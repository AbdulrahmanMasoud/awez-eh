<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Domains\RealEstate\Enums\Finishing;
use App\Domains\RealEstate\Enums\PropertyType;
use Brick\Money\Money;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;

/**
 * The rules a property's fields share between create and edit. The conversions and the rules every
 * content domain shares are SharedRules'.
 */
final class PropertyRules
{
    private const int MAX_TITLE = 120;

    private const int MAX_DESCRIPTION = 5000;

    private const int MAX_NOTE = 255;

    private const int MAX_AREA = 1_000_000;

    private const int MAX_ROOMS = 50;

    private const int LOWEST_FLOOR = -3;

    private const int HIGHEST_FLOOR = 200;

    /**
     * @return array<string, list<string|Enum|Exists>>
     */
    public static function fields(): array
    {
        return [
            'type' => [Rule::enum(PropertyType::class)],
            'title' => ['string', 'min:5', 'max:'.self::MAX_TITLE],
            'description' => ['string', 'min:10', 'max:'.self::MAX_DESCRIPTION],
            'price' => self::pounds(),
            'area_m2' => ['integer', 'min:1', 'max:'.self::MAX_AREA],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_ROOMS],
            'bathrooms' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_ROOMS],
            'floor' => ['nullable', 'integer', 'min:'.self::LOWEST_FLOOR, 'max:'.self::HIGHEST_FLOOR],
            'furnished' => ['boolean'],
            'finishing' => ['nullable', Rule::enum(Finishing::class)],
            'district_id' => ['uuid', Rule::exists('districts', 'id')],
            'address_note' => ['nullable', 'string', 'max:'.self::MAX_NOTE],
            'lat' => SharedRules::latitude(),
            'lng' => SharedRules::longitude(),
            'photos' => ['array'],
            'photos.*' => ['string', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function pounds(): array
    {
        return SharedRules::pounds();
    }

    public static function money(mixed $pounds): Money
    {
        return SharedRules::money($pounds);
    }

    /**
     * @return array<string, string>
     */
    public static function attributeNames(): array
    {
        return SharedRules::attributeNames('real_estate.attributes');
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    public static function strings(array $values): array
    {
        return SharedRules::strings($values);
    }
}
