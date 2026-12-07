<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Requests;

use App\Domains\Requests\Data\OpenRequestFilters;
use App\Domains\Requests\Enums\RequestArea;
use App\Http\SignedInRequest;
use App\Http\Validation\RequestRules;
use App\Http\Validation\SearchRules;
use App\Support\Search\SearchTerm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListOpenRequestsRequest extends FormRequest
{
    use SignedInRequest;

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
            // Only the areas of the public feed: the others are never listed here.
            'area' => ['nullable', Rule::in(array_map(fn (RequestArea $area): string => $area->value, RequestArea::publicAreas()))],
            'district_id' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:'.SearchTerm::MAX_LENGTH],
            'cursor' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return RequestRules::attributeNames();
    }

    public function toData(): OpenRequestFilters
    {
        return new OpenRequestFilters(
            area: $this->enum('area', RequestArea::class),
            districtId: $this->filled('district_id') ? $this->string('district_id')->toString() : null,
            search: SearchRules::search($this),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'area' => ['description' => '`marketplace` or `other`; both when left out.', 'example' => 'marketplace'],
            'district_id' => ['description' => 'One district.', 'example' => null],
            ...SearchRules::queryParameters('open requests of the feed'),
            'cursor' => ['description' => 'The `next_cursor` of the previous page.', 'example' => null],
        ];
    }
}
