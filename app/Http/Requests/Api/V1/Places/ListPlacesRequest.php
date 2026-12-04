<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Places\Data\PlaceFilters;
use App\Domains\Places\Enums\PlaceSort;
use App\Http\Validation\PlaceRules;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListPlacesRequest extends FormRequest
{
    /** Without one, "near" means within 5 km. */
    public const int DEFAULT_RADIUS_METERS = 5_000;

    public const int MAX_RADIUS_METERS = 20_000;

    private const int MIN_RADIUS_METERS = 100;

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
            'lat' => ['nullable', 'required_with:lng', 'required_if:sort,nearest', ...SharedRules::latitude()],
            'lng' => ['nullable', 'required_with:lat', 'required_if:sort,nearest', ...SharedRules::longitude()],
            'radius_m' => ['nullable', 'integer', 'min:'.self::MIN_RADIUS_METERS, 'max:'.self::MAX_RADIUS_METERS],
            'open_now' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
            'delivers' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
            'has_offers' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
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
        $near = $this->filled('lat') ? new Point($this->float('lat'), $this->float('lng')) : null;

        return new PlaceFilters(
            categoryId: $this->filled('category_id') ? $this->string('category_id')->toString() : null,
            districtId: $this->filled('district_id') ? $this->string('district_id')->toString() : null,
            near: $near,
            radiusMeters: $near instanceof Point ? ($this->filled('radius_m') ? $this->integer('radius_m') : self::DEFAULT_RADIUS_METERS) : null,
            openNow: $this->boolean('open_now'),
            delivers: $this->filled('delivers') ? $this->boolean('delivers') : null,
            hasOffers: $this->boolean('has_offers'),
            sort: $this->enum('sort', PlaceSort::class) ?? PlaceSort::Newest,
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
            'lat' => ['description' => 'With `lng`: only places within `radius_m` of this point.', 'example' => 30.3705],
            'lng' => ['description' => 'With `lat`.', 'example' => 30.5085],
            'radius_m' => ['description' => 'Metres, 100 to 20,000; 5,000 by default.', 'example' => 3000],
            'open_now' => ['description' => '`true` keeps the places open at the moment of the request.', 'example' => 'true'],
            'delivers' => ['description' => '`true` or `false`.', 'example' => null],
            'has_offers' => ['description' => '`true` keeps the places with an offer running now.', 'example' => null],
            'sort' => ['description' => '`newest` (default), `name`, or `nearest` (needs `lat` and `lng`; each place then carries `distance_m`).', 'example' => 'newest'],
            'cursor' => ['description' => 'The `next_cursor` of the previous page.', 'example' => null],
        ];
    }
}
