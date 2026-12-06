<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;

/**
 * The rules a used item's fields share between create and edit. The conversions and the rules
 * every content domain shares are SharedRules'.
 */
final class UsedItemRules
{
    private const int MAX_TITLE = 120;

    private const int MAX_DESCRIPTION = 3000;

    /**
     * @return array<string, list<string|Enum|Exists>>
     */
    public static function fields(): array
    {
        return [
            'category' => [Rule::enum(UsedItemCategory::class)],
            'title' => ['string', 'min:5', 'max:'.self::MAX_TITLE],
            'description' => ['string', 'min:10', 'max:'.self::MAX_DESCRIPTION],
            'price' => SharedRules::pounds(),
            'negotiable' => ['boolean'],
            'condition' => [Rule::enum(ItemCondition::class)],
            'district_id' => ['uuid', Rule::exists('districts', 'id')],
            // The pin is optional: a district is enough to sell a chair.
            'lat' => ['nullable', 'required_with:lng', ...SharedRules::latitude()],
            'lng' => ['nullable', 'required_with:lat', ...SharedRules::longitude()],
            'photos' => ['array'],
            'photos.*' => ['string', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributeNames(): array
    {
        return SharedRules::attributeNames('marketplace.attributes');
    }
}
