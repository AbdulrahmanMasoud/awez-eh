<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Services;

use App\Domains\Services\Data\ProviderFilters;
use App\Domains\Services\Enums\ProviderBadge;
use App\Domains\Services\Enums\ProviderSort;
use App\Http\Validation\ProviderRules;
use App\Http\Validation\SearchRules;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListProvidersRequest extends FormRequest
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
            'trade_id' => ['nullable', 'array'],
            'trade_id.*' => ['uuid'],
            'district_id' => ['nullable', 'uuid'],
            'verified' => ['nullable', Rule::in(SharedRules::BOOLEANS)],
            'badge' => ['nullable', Rule::enum(ProviderBadge::class)],
            'lat' => ['nullable', 'required_with:lng', 'required_if:sort,nearest', ...SharedRules::latitude()],
            'lng' => ['nullable', 'required_with:lat', 'required_if:sort,nearest', ...SharedRules::longitude()],
            ...SearchRules::rules(),
            'sort' => ['nullable', Rule::enum(ProviderSort::class)],
            'cursor' => ['nullable', 'string'],
        ];
    }

    public function attributes(): array
    {
        return ProviderRules::attributeNames();
    }

    public function toData(): ProviderFilters
    {
        return new ProviderFilters(
            tradeIds: SharedRules::strings($this->array('trade_id')),
            districtId: $this->filled('district_id') ? $this->string('district_id')->toString() : null,
            verified: $this->filled('verified') ? $this->boolean('verified') : null,
            near: $this->filled('lat') ? new Point($this->float('lat'), $this->float('lng')) : null,
            sort: $this->enum('sort', ProviderSort::class) ?? ($this->filled('q') ? ProviderSort::Relevance : ProviderSort::Rating),
            search: SearchRules::search($this),
            badge: $this->enum('badge', ProviderBadge::class),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'trade_id' => ['description' => 'One or more trades: `trade_id[]=…`. A craftsman with any of them is listed.', 'example' => []],
            'district_id' => ['description' => 'The district they work from.', 'example' => null],
            'verified' => ['description' => '`true` for craftsmen with the verified badge, `false` for the others.', 'example' => 'true'],
            'badge' => ['description' => 'Only craftsmen with this badge: `verified`, `quick_reply` (answers bookings fast), `many_jobs` or `top_rated`.', 'example' => null],
            'lat' => ['description' => 'With `lng`: only craftsmen whose own service radius reaches this point.', 'example' => 30.3705],
            'lng' => ['description' => 'With `lat`.', 'example' => 30.5085],
            ...SearchRules::queryParameters('craftsmen'),
            'sort' => ['description' => '`rating` (default), `nearest` (needs `lat` and `lng`), `jobs_done` or `newest`. `relevance` (needs `q`; the default when `q` is sent).', 'example' => 'rating'],
            'cursor' => ['description' => 'The `next_cursor` of the previous page.', 'example' => null],
        ];
    }
}
