<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Marketplace;

use App\Domains\Marketplace\Data\UsedItemChanges;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Models\UsedItem;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\SharedRules;
use App\Http\Validation\UsedItemRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelData\Optional;

final class UpdateUsedItemRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        // Someone else's draft answers 404, a public one 403 (UsedItemPolicy).
        Gate::authorize('update', $this->content(UsedItem::class));

        return true;
    }

    /**
     * Only the fields sent are checked and changed. What an item must have cannot be emptied; the
     * pin can, by sending `lat` and `lng` as null.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $fields = array_map(fn (array $rules): array => ['sometimes', ...$rules], UsedItemRules::fields());

        foreach (['category', 'title', 'description', 'price', 'condition', 'district_id'] as $name) {
            $fields[$name] = ['sometimes', 'required', ...UsedItemRules::fields()[$name]];
        }

        return [
            ...$fields,
            // Both or neither, null included: required_with reads a null as missing.
            'lat' => ['present_with:lng', ...UsedItemRules::fields()['lat']],
            'lng' => ['present_with:lat', ...UsedItemRules::fields()['lng']],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return UsedItemRules::attributeNames();
    }

    public function toData(): UsedItemChanges
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();
        $sent = fn (string $key): bool => array_key_exists($key, $valid);
        $optional = Optional::create();

        return new UsedItemChanges(
            category: $sent('category') ? UsedItemCategory::from($this->string('category')->toString()) : $optional,
            title: $sent('title') ? trim($this->string('title')->toString()) : $optional,
            description: $sent('description') ? trim($this->string('description')->toString()) : $optional,
            price: $sent('price') ? SharedRules::money($valid['price']) : $optional,
            negotiable: $sent('negotiable') ? $this->boolean('negotiable') : $optional,
            condition: $sent('condition') ? ItemCondition::from($this->string('condition')->toString()) : $optional,
            districtId: $sent('district_id') ? $this->string('district_id')->toString() : $optional,
            location: $sent('lat') ? ($this->filled('lat') ? new Point($this->float('lat'), $this->float('lng')) : null) : $optional,
            photos: $sent('photos') ? SharedRules::strings($this->array('photos')) : $optional,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'title' => ['description' => 'Any field of POST /used-items but `submit`; only those sent change. Anything but the price and `negotiable` sends a published item back to review.', 'example' => 'غسالة توشيبا 7 كيلو بالضمان'],
            'price' => ['description' => 'In pounds. A change of price keeps a published item public.', 'example' => '4200'],
            'negotiable' => ['description' => 'Keeps a published item public too.', 'example' => false],
            'lat' => ['description' => 'With `lng`. Send both as null to remove the pin.', 'example' => 30.3705],
            'lng' => ['description' => 'With `lat`.', 'example' => 30.5085],
            'photos' => ['description' => 'The whole ordered list: ids of photos it keeps and of uploads to add. A photo left out is removed. A new photo sends a published item back to review.', 'example' => ['019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e']],
        ];
    }
}
