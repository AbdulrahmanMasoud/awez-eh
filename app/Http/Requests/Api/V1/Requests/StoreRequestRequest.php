<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Requests;

use App\Domains\Requests\Data\NewRequest;
use App\Domains\Requests\Enums\RequestArea;
use App\Http\SignedInRequest;
use App\Http\Validation\RequestRules;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreRequestRequest extends FormRequest
{
    use SignedInRequest;

    /** Every signed-in resident may ask; the Action checks the number and the limits. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        // Read before it is validated: anything but one word is no area, and the rule below says so.
        $sent = $this->input('area');
        $area = is_string($sent) ? RequestArea::tryFrom($sent) : null;

        return [
            'area' => ['required', Rule::enum(RequestArea::class)],
            // Who is told is found by the trade or the category: each belongs to its own area.
            'trade_id' => [
                Rule::requiredIf($area === RequestArea::Services), Rule::prohibitedIf($area !== RequestArea::Services),
                'uuid', Rule::exists('trades', 'id')->where('is_active', true),
            ],
            'place_category_id' => [
                Rule::requiredIf($area === RequestArea::Places), Rule::prohibitedIf($area !== RequestArea::Places),
                'uuid', Rule::exists('place_categories', 'id')->where('is_active', true),
            ],
            'body' => ['required', ...RequestRules::body()],
            'budget' => ['nullable', ...SharedRules::pounds()],
            // A district or a pin, at least one: it is how the right people are found.
            'district_id' => ['nullable', 'required_without:lat', 'uuid', Rule::exists('districts', 'id')],
            'lat' => ['nullable', 'required_with:lng', ...SharedRules::latitude()],
            'lng' => ['nullable', 'required_with:lat', ...SharedRules::longitude()],
            'photos' => ['array'],
            'photos.*' => ['string', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return RequestRules::attributeNames();
    }

    public function toData(): NewRequest
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();

        return new NewRequest(
            area: RequestArea::from($this->string('area')->toString()),
            tradeId: $this->filled('trade_id') ? $this->string('trade_id')->toString() : null,
            placeCategoryId: $this->filled('place_category_id') ? $this->string('place_category_id')->toString() : null,
            body: trim($this->string('body')->toString()),
            budget: $this->filled('budget') ? SharedRules::money($valid['budget'] ?? null) : null,
            districtId: $this->filled('district_id') ? $this->string('district_id')->toString() : null,
            location: $this->filled('lat') ? new Point($this->float('lat'), $this->float('lng')) : null,
            photos: SharedRules::strings($this->array('photos')),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'area' => ['description' => '`real_estate`, `services`, `places`, `marketplace` or `other`. It decides who is told.', 'example' => 'services'],
            'trade_id' => ['description' => 'Required for `services`, refused otherwise: the trade asked for (GET /services/options).', 'example' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'],
            'place_category_id' => ['description' => 'Required for `places`, refused otherwise: the category asked for (GET /places/options).', 'example' => null],
            'body' => ['description' => 'What the resident wants, 10 to 1,000 characters. A phone number or a link is refused: contact goes through the replies.', 'example' => 'محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.'],
            'budget' => ['description' => 'Optional, in Egyptian pounds, up to two decimals.', 'example' => '500'],
            'district_id' => ['description' => 'A district, or a pin (`lat` and `lng`): at least one.', 'example' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02'],
            'lat' => ['description' => 'The pin, with `lng`. Those it is shown to see it rounded to about 100 m.', 'example' => 30.3705],
            'lng' => ['description' => 'With `lat`.', 'example' => 30.5085],
            'photos' => ['description' => 'Ids of the resident\'s uploads (POST /uploads), in order. Up to 3.', 'example' => []],
        ];
    }
}
