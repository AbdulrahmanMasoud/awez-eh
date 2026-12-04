<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Http\OwnPlace;
use App\Http\Validation\SharedRules;
use Illuminate\Foundation\Http\FormRequest;

final class ReorderPlaceItemsRequest extends FormRequest
{
    use OwnPlace;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['uuid', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function itemIds(): array
    {
        return SharedRules::strings($this->array('items'));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'items' => ['description' => 'The place\'s item ids in the order wanted. Items left out follow, in the order they had.', 'example' => ['019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c05', '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c04']],
        ];
    }
}
