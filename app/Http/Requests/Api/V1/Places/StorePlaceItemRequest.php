<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Places\Data\PlaceItemData;
use App\Http\OwnPlace;
use App\Http\Validation\PlaceRules;
use App\Http\Validation\SharedRules;
use Illuminate\Foundation\Http\FormRequest;
use Spatie\LaravelData\Optional;

final class StorePlaceItemRequest extends FormRequest
{
    use OwnPlace;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = PlaceRules::item();

        return [...$rules, 'name' => ['required', ...$rules['name']]];
    }

    public function toData(): PlaceItemData
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();
        $sent = fn (string $key): bool => array_key_exists($key, $valid);
        $optional = Optional::create();
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->toString()) : null;

        return new PlaceItemData(
            name: $sent('name') ? trim($this->string('name')->toString()) : $optional,
            description: $sent('description') ? $text('description') : $optional,
            section: $sent('section') ? $text('section') : $optional,
            price: $sent('price') ? ($this->filled('price') ? SharedRules::money($valid['price']) : null) : $optional,
            isAvailable: $sent('is_available') ? $this->boolean('is_available') : $optional,
            photo: $sent('photo') ? $text('photo') : $optional,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'name' => ['description' => 'The dish or the product, up to 120 characters.', 'example' => 'طبق كشري كبير'],
            'description' => ['description' => 'Optional, up to 500 characters.', 'example' => null],
            'section' => ['description' => 'Optional heading the item sits under on the menu, up to 60 characters.', 'example' => 'الأطباق'],
            'price' => ['description' => 'Optional, in pounds, up to two decimals. Without one the item shows "ask in the shop".', 'example' => '40'],
            'is_available' => ['description' => 'Defaults to true.', 'example' => true],
            'photo' => ['description' => 'The id of one of the owner\'s uploads (POST /uploads).', 'example' => null],
        ];
    }
}
