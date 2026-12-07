<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\RealEstate;

use App\Domains\RealEstate\Data\PropertyFilters;
use App\Domains\RealEstate\Enums\Finishing;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Enums\PropertySort;
use App\Domains\RealEstate\Enums\PropertyType;
use App\Http\Validation\NearRules;
use App\Http\Validation\PropertyRules;
use App\Http\Validation\SearchRules;
use App\Http\Validation\SharedRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListPropertiesRequest extends FormRequest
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
            'purpose' => ['nullable', Rule::enum(PropertyPurpose::class)],
            'type' => ['nullable', 'array'],
            'type.*' => [Rule::enum(PropertyType::class)],
            'district_id' => ['nullable', 'array'],
            'district_id.*' => ['uuid'],
            'price_min' => ['nullable', ...PropertyRules::pounds()],
            // gte fails when the other field is missing, so it is asked only with both.
            'price_max' => ['nullable', ...PropertyRules::pounds(), ...($this->filled('price_min') ? ['gte:price_min'] : [])],
            'area_min' => ['nullable', 'integer', 'min:1'],
            'area_max' => ['nullable', 'integer', 'min:1', ...($this->filled('area_min') ? ['gte:area_min'] : [])],
            'bedrooms_min' => ['nullable', 'integer', 'min:0'],
            'furnished' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
            'finishing' => ['nullable', Rule::enum(Finishing::class)],
            'brokered' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
            ...NearRules::rules(),
            ...SearchRules::rules(),
            'sort' => ['nullable', Rule::enum(PropertySort::class)],
            'cursor' => ['nullable', 'string'],
        ];
    }

    public function attributes(): array
    {
        return PropertyRules::attributeNames();
    }

    public function toData(): PropertyFilters
    {
        return new PropertyFilters(
            purpose: $this->enum('purpose', PropertyPurpose::class),
            types: array_map(PropertyType::from(...), PropertyRules::strings($this->array('type'))),
            districtIds: PropertyRules::strings($this->array('district_id')),
            priceMin: $this->filled('price_min') ? PropertyRules::money($this->input('price_min')) : null,
            priceMax: $this->filled('price_max') ? PropertyRules::money($this->input('price_max')) : null,
            areaMin: $this->filled('area_min') ? $this->integer('area_min') : null,
            areaMax: $this->filled('area_max') ? $this->integer('area_max') : null,
            bedroomsMin: $this->filled('bedrooms_min') ? $this->integer('bedrooms_min') : null,
            furnished: $this->filled('furnished') ? $this->boolean('furnished') : null,
            finishing: $this->enum('finishing', Finishing::class),
            brokered: $this->filled('brokered') ? $this->boolean('brokered') : null,
            near: NearRules::point($this),
            radiusMeters: NearRules::radius($this),
            sort: $this->enum('sort', PropertySort::class) ?? ($this->filled('q') ? PropertySort::Relevance : PropertySort::Newest),
            search: SearchRules::search($this),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'purpose' => ['description' => '`sale` or `rent`.', 'example' => 'rent'],
            'type' => ['description' => 'One or more types: `type[]=apartment&type[]=duplex`.', 'example' => ['apartment']],
            'district_id' => ['description' => 'One or more districts: `district_id[]=…`.', 'example' => []],
            'price_min' => ['description' => 'In pounds.', 'example' => '3000'],
            'price_max' => ['description' => 'In pounds.', 'example' => '9000'],
            'area_min' => ['description' => 'Square metres.', 'example' => 90],
            'area_max' => ['description' => 'Square metres.', 'example' => 200],
            'bedrooms_min' => ['description' => 'At least this many bedrooms.', 'example' => 2],
            'furnished' => ['description' => '`true` or `false`.', 'example' => 'false'],
            'finishing' => ['description' => 'GET /real-estate/options.', 'example' => 'finished'],
            'brokered' => ['description' => '`true` for the platform\'s own listings.', 'example' => null],
            ...NearRules::queryParameters('properties'),
            ...SearchRules::queryParameters('properties'),
            'sort' => ['description' => '`newest` (default), `price_asc`, `price_desc`, or `nearest` (needs `lat` and `lng`). `relevance` (needs `q`; the default when `q` is sent).', 'example' => 'newest'],
            'cursor' => ['description' => 'The `next_cursor` of the previous page.', 'example' => null],
        ];
    }
}
