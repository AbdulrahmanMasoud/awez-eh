<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Favorites;

use App\Domains\Favorites\Support\FavoriteKinds;
use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListFavoritesRequest extends FormRequest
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
            'type' => ['nullable', Rule::in(FavoriteKinds::types())],
            'cursor' => ['nullable', 'string'],
        ];
    }

    public function type(): ?string
    {
        return $this->filled('type') ? $this->string('type')->toString() : null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'type' => ['description' => 'Only this kind: `property`, `provider`, `place` or `used_item`.', 'example' => 'property'],
            'cursor' => ['description' => 'The `next_cursor` of the previous page.', 'example' => null],
        ];
    }
}
