<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Services;

use App\Domains\Services\Data\ProviderChanges;
use App\Http\OwnProvider;
use App\Http\Validation\ProviderRules;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Spatie\LaravelData\Optional;

final class UpdateProviderRequest extends FormRequest
{
    use OwnProvider;

    /** The profile is the token's own account's: there is no id to get wrong. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only the fields sent are checked and changed. The trades and their primary travel together.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $fields = array_map(fn (array $rules): array => ['sometimes', ...$rules], ProviderRules::fields());
        $plain = ProviderRules::fields();

        return [
            ...$fields,
            'display_name' => ['sometimes', 'required', ...$plain['display_name']],
            'district_id' => ['sometimes', 'required', ...$plain['district_id']],
            'service_radius_km' => ['sometimes', 'required', ...$plain['service_radius_km']],
            'trade_ids' => ['required_with:primary_trade_id', ...$plain['trade_ids']],
            'primary_trade_id' => ['required_with:trade_ids', ...$plain['primary_trade_id']],
            'lat' => ['required_with:lng', ...$plain['lat']],
            'lng' => ['required_with:lat', ...$plain['lng']],
            'avatar' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => ProviderRules::checkPriceRanges($this->input('prices'), $validator->errors())];
    }

    public function attributes(): array
    {
        return ProviderRules::attributeNames();
    }

    public function toData(): ProviderChanges
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();
        $sent = fn (string $key): bool => array_key_exists($key, $valid);
        $optional = Optional::create();

        return new ProviderChanges(
            displayName: $sent('display_name') ? trim($this->string('display_name')->toString()) : $optional,
            bio: $sent('bio') ? ($this->filled('bio') ? trim($this->string('bio')->toString()) : null) : $optional,
            tradeIds: $sent('trade_ids') ? SharedRules::strings($this->array('trade_ids')) : $optional,
            primaryTradeId: $sent('primary_trade_id') ? $this->string('primary_trade_id')->toString() : $optional,
            prices: $sent('prices') ? ProviderRules::priceLines($this->array('prices')) : $optional,
            districtId: $sent('district_id') ? $this->string('district_id')->toString() : $optional,
            location: $sent('lat') ? new Point($this->float('lat'), $this->float('lng')) : $optional,
            serviceRadiusMeters: $sent('service_radius_km') ? ProviderRules::meters($this->integer('service_radius_km')) : $optional,
            yearsExperience: $sent('years_experience') ? ($this->filled('years_experience') ? $this->integer('years_experience') : null) : $optional,
            avatar: $sent('avatar') ? ($this->filled('avatar') ? $this->string('avatar')->toString() : null) : $optional,
            workPhotos: $sent('work_photos') ? SharedRules::strings($this->array('work_photos')) : $optional,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'display_name' => ['description' => 'Any field of POST /me/provider but `submit`; only those sent change.', 'example' => 'الأسطى محمود السباك'],
            'prices' => ['description' => 'The whole price list, in order. A change of prices alone keeps a published profile public.', 'example' => [['label' => 'المعاينة', 'price_from' => '120', 'price_to' => null, 'unit' => 'visit']]],
            'service_radius_km' => ['description' => '1 to 30 km. A change of the radius alone keeps a published profile public.', 'example' => 15],
            'trade_ids' => ['description' => 'The whole list, sent with `primary_trade_id`.', 'example' => ['019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01']],
            'primary_trade_id' => ['description' => 'Sent with `trade_ids`.', 'example' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'],
            'avatar' => ['description' => 'An upload\'s id for a new picture (back to review), or null to remove it.', 'example' => null],
            'work_photos' => ['description' => 'The whole ordered list: ids of photos it keeps and of uploads to add. A photo left out is removed. A new photo sends a published profile back to review.', 'example' => ['019ac0d2-4b20-71aa-9d3c-0e1f2a3b4c5d']],
        ];
    }
}
