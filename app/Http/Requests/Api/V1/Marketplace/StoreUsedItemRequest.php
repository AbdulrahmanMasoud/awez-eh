<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Marketplace;

use App\Domains\Marketplace\Data\NewUsedItem;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Http\SignedInRequest;
use App\Http\Validation\SharedRules;
use App\Http\Validation\UsedItemRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;

final class StoreUsedItemRequest extends FormRequest
{
    use SignedInRequest;

    /** Every signed-in resident may sell; the Action checks the number and the limits. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $fields = UsedItemRules::fields();

        foreach (['category', 'title', 'description', 'price', 'condition', 'district_id'] as $name) {
            $fields[$name] = ['required', ...$fields[$name]];
        }

        return [...$fields, 'submit' => ['boolean']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return UsedItemRules::attributeNames();
    }

    public function toData(): NewUsedItem
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();

        return new NewUsedItem(
            category: UsedItemCategory::from($this->string('category')->toString()),
            title: trim($this->string('title')->toString()),
            description: trim($this->string('description')->toString()),
            price: SharedRules::money($valid['price']),
            negotiable: $this->boolean('negotiable'),
            condition: ItemCondition::from($this->string('condition')->toString()),
            districtId: $this->string('district_id')->toString(),
            location: $this->filled('lat') ? new Point($this->float('lat'), $this->float('lng')) : null,
            photos: SharedRules::strings($this->array('photos')),
            submit: $this->boolean('submit'),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'category' => ['description' => 'One of the categories (GET /marketplace/options).', 'example' => 'appliances'],
            'title' => ['description' => 'A short title, 5 to 120 characters.', 'example' => 'غسالة توشيبا 7 كيلو'],
            'description' => ['description' => 'The details, 10 to 3,000 characters.', 'example' => 'مستعملة سنتين، شغالة كويس ومعاها الضمان.'],
            'price' => ['description' => 'In Egyptian pounds, up to two decimals.', 'example' => '4500'],
            'negotiable' => ['description' => 'Whether the price can be discussed. Defaults to false.', 'example' => true],
            'condition' => ['description' => '`new`, `like_new`, `good` or `fair` (GET /marketplace/options).', 'example' => 'good'],
            'district_id' => ['description' => 'One of the districts (GET /marketplace/options).', 'example' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'],
            'lat' => ['description' => 'Optional pin on the map, with `lng`. Residents see it rounded to about 100 m. Without one the item is never listed as "near".', 'example' => 30.3705],
            'lng' => ['description' => 'With `lat`.', 'example' => 30.5085],
            'photos' => ['description' => 'Ids of the resident\'s uploads (POST /uploads), in order. Up to 10.', 'example' => ['019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01']],
            'submit' => ['description' => 'true sends it to review now; otherwise it is a draft.', 'example' => true],
        ];
    }
}
