<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Marketplace;

use App\Domains\Marketplace\Data\UsedItemFilters;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Enums\UsedItemSort;
use App\Http\Validation\NearRules;
use App\Http\Validation\SearchRules;
use App\Http\Validation\SharedRules;
use App\Http\Validation\UsedItemRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListUsedItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'category' => ['nullable', 'array'],
            'category.*' => [Rule::enum(UsedItemCategory::class)],
            'condition' => ['nullable', Rule::enum(ItemCondition::class)],
            'price_min' => ['nullable', ...SharedRules::pounds()],
            // gte fails when the other field is missing, so it is asked only with both.
            'price_max' => ['nullable', ...SharedRules::pounds(), ...($this->filled('price_min') ? ['gte:price_min'] : [])],
            'negotiable' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
            'district_id' => ['nullable', 'uuid'],
            ...NearRules::rules(),
            ...SearchRules::rules(),
            'sort' => ['nullable', Rule::enum(UsedItemSort::class)],
            'cursor' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return UsedItemRules::attributeNames();
    }

    public function toData(): UsedItemFilters
    {
        return new UsedItemFilters(
            categories: array_map(UsedItemCategory::from(...), SharedRules::strings($this->array('category'))),
            condition: $this->enum('condition', ItemCondition::class),
            priceMin: $this->filled('price_min') ? SharedRules::money($this->input('price_min')) : null,
            priceMax: $this->filled('price_max') ? SharedRules::money($this->input('price_max')) : null,
            negotiable: $this->filled('negotiable') ? $this->boolean('negotiable') : null,
            districtId: $this->filled('district_id') ? $this->string('district_id')->toString() : null,
            near: NearRules::point($this),
            radiusMeters: NearRules::radius($this),
            sort: $this->enum('sort', UsedItemSort::class) ?? ($this->filled('q') ? UsedItemSort::Relevance : UsedItemSort::Newest),
            search: SearchRules::search($this),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'category' => ['description' => 'One or more categories: `category[]=furniture&category[]=kids`.', 'example' => ['furniture']],
            'condition' => ['description' => '`new`, `like_new`, `good` or `fair`.', 'example' => 'good'],
            'price_min' => ['description' => 'In pounds.', 'example' => '500'],
            'price_max' => ['description' => 'In pounds.', 'example' => '9000'],
            'negotiable' => ['description' => '`true` or `false`.', 'example' => 'true'],
            'district_id' => ['description' => 'One district (GET /marketplace/options).', 'example' => null],
            ...NearRules::queryParameters('items'),
            ...SearchRules::queryParameters('used items'),
            'sort' => ['description' => '`newest` (default), `price_asc`, `price_desc`, or `nearest` (needs `lat` and `lng`; each item then carries `distance_m`). `relevance` (needs `q`; the default when `q` is sent).', 'example' => 'newest'],
            'cursor' => ['description' => 'The `next_cursor` of the previous page.', 'example' => null],
        ];
    }
}
