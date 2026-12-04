<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Services;

use App\Domains\Services\Data\NewProvider;
use App\Http\SignedInRequest;
use App\Http\Validation\ProviderRules;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class StoreProviderRequest extends FormRequest
{
    use SignedInRequest;

    /** Every signed-in resident may become a craftsman; the Action checks the number and that they have no profile yet. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $fields = ProviderRules::fields();

        foreach (['display_name', 'trade_ids', 'primary_trade_id', 'district_id', 'lat', 'lng', 'service_radius_km'] as $name) {
            $fields[$name] = ['required', ...$fields[$name]];
        }

        return [
            ...$fields,
            'avatar' => ['nullable', 'string'],
            'submit' => ['boolean'],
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

    public function toData(): NewProvider
    {
        return new NewProvider(
            displayName: trim($this->string('display_name')->toString()),
            bio: $this->filled('bio') ? trim($this->string('bio')->toString()) : null,
            tradeIds: SharedRules::strings($this->array('trade_ids')),
            primaryTradeId: $this->string('primary_trade_id')->toString(),
            prices: ProviderRules::priceLines($this->array('prices')),
            districtId: $this->string('district_id')->toString(),
            location: new Point($this->float('lat'), $this->float('lng')),
            serviceRadiusMeters: ProviderRules::meters($this->integer('service_radius_km')),
            yearsExperience: $this->filled('years_experience') ? $this->integer('years_experience') : null,
            avatar: $this->filled('avatar') ? $this->string('avatar')->toString() : null,
            workPhotos: SharedRules::strings($this->array('work_photos')),
            submit: $this->boolean('submit'),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'display_name' => ['description' => 'The name residents see, 3 to 80 characters.', 'example' => 'الأسطى محمود السباك'],
            'bio' => ['description' => 'Optional, up to 2,000 characters.', 'example' => 'تركيب وصيانة الأدوات الصحية وكشف التسريبات. خبرة 12 سنة.'],
            'trade_ids' => ['description' => 'One to five trades (GET /services/options).', 'example' => ['019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01']],
            'primary_trade_id' => ['description' => 'The main trade: one of `trade_ids`.', 'example' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'],
            'prices' => ['description' => 'The whole price list, in order: up to 20 lines.', 'example' => [['label' => 'المعاينة', 'price_from' => '100', 'price_to' => null, 'unit' => 'visit']]],
            'prices.*.label' => ['description' => 'What the price is for.', 'example' => 'المعاينة'],
            'prices.*.price_from' => ['description' => 'In pounds, up to two decimals. Optional.', 'example' => '100'],
            'prices.*.price_to' => ['description' => 'In pounds: the top of a range, not under `price_from`. Optional.', 'example' => null],
            'prices.*.unit' => ['description' => '`visit`, `hour`, `job` or `square_meter`.', 'example' => 'visit'],
            'district_id' => ['description' => 'One of the districts (GET /services/options).', 'example' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'],
            'lat' => ['description' => 'The pin of where they work from. Residents see it rounded to about 100 m.', 'example' => 30.3705],
            'lng' => ['description' => 'The pin of where they work from.', 'example' => 30.5085],
            'service_radius_km' => ['description' => 'How far they go for a job: 1 to 30 km.', 'example' => 10],
            'years_experience' => ['description' => 'Optional.', 'example' => 12],
            'avatar' => ['description' => 'The id of one of the craftsman\'s uploads (POST /uploads). Optional.', 'example' => null],
            'work_photos' => ['description' => 'Ids of the craftsman\'s uploads, in order. Up to the photo limit.', 'example' => ['019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01']],
            'submit' => ['description' => 'true sends it to review now; otherwise it is a draft.', 'example' => true],
        ];
    }
}
