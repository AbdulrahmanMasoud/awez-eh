<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Places\Data\PlaceFilters;
use App\Domains\Places\Enums\PlaceSort;
use App\Http\Validation\NearRules;
use App\Http\Validation\PlaceRules;
use App\Http\Validation\SearchRules;
use App\Http\Validation\SharedRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListPlacesRequest extends FormRequest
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
            'category_id' => ['nullable', 'uuid'],
            'district_id' => ['nullable', 'uuid'],
            ...NearRules::rules(),
            'open_now' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
            'delivers' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
            'has_offers' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
            ...SearchRules::rules(),
            'sort' => ['nullable', Rule::enum(PlaceSort::class)],
            'cursor' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return PlaceRules::attributeNames();
    }

    public function toData(): PlaceFilters
    {
        return new PlaceFilters(
            categoryId: $this->filled('category_id') ? $this->string('category_id')->toString() : null,
            districtId: $this->filled('district_id') ? $this->string('district_id')->toString() : null,
            near: NearRules::point($this),
            radiusMeters: NearRules::radius($this),
            openNow: $this->boolean('open_now'),
            delivers: $this->filled('delivers') ? $this->boolean('delivers') : null,
            hasOffers: $this->boolean('has_offers'),
            sort: $this->enum('sort', PlaceSort::class) ?? ($this->filled('q') ? PlaceSort::Relevance : PlaceSort::Newest),
            search: SearchRules::search($this),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'category_id' => ['description' => 'A category of GET /places/options. A parent includes its subcategories.', 'example' => null],
            'district_id' => ['description' => 'One of the districts (GET /places/options).', 'example' => null],
            ...NearRules::queryParameters('places'),
            'open_now' => ['description' => '`true` keeps the places open at the moment of the request.', 'example' => 'true'],
            'delivers' => ['description' => '`true` or `false`.', 'example' => null],
            'has_offers' => ['description' => '`true` keeps the places with an offer running now.', 'example' => null],
            ...SearchRules::queryParameters('places'),
            'sort' => ['description' => '`newest` (default), `name`, or `nearest` (needs `lat` and `lng`; each place then carries `distance_m`). `relevance` (needs `q`; the default when `q` is sent).', 'example' => 'newest'],
            'cursor' => ['description' => 'The `next_cursor` of the previous page.', 'example' => null],
        ];
    }
}
