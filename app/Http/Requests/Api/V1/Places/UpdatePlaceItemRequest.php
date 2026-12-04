<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Places\Data\PlaceItemData;
use App\Domains\Places\Models\PlaceItem;
use App\Http\OwnPlace;
use App\Http\Validation\PlaceRules;
use App\Http\Validation\SharedRules;
use Illuminate\Foundation\Http\FormRequest;
use Spatie\LaravelData\Optional;

final class UpdatePlaceItemRequest extends FormRequest
{
    use OwnPlace;

    /**
     * Only the fields sent are checked and changed.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = array_map(fn (array $rules): array => ['sometimes', ...$rules], PlaceRules::item());

        return [...$rules, 'name' => ['sometimes', 'required', ...PlaceRules::item()['name']]];
    }

    public function item(): PlaceItem
    {
        return $this->content(PlaceItem::class);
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
            'name' => ['description' => 'Any field of POST /places/{id}/items; only those sent change.', 'example' => 'طبق كشري وسط'],
            'price' => ['description' => 'In pounds, or null for no price.', 'example' => '30'],
            'is_available' => ['description' => 'false shows the item as not available now.', 'example' => false],
            'photo' => ['description' => 'An upload\'s id for a new photo, the current photo\'s id to keep it, or null to remove it.', 'example' => null],
        ];
    }
}
