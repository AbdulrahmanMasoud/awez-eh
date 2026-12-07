<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Favorites;

use App\Domains\Favorites\Support\FavoriteKinds;
use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * For saving and removing: the kind and the id are the route's, the body is empty.
 */
final class FavoriteRequest extends FormRequest
{
    use SignedInRequest;

    public function authorize(): bool
    {
        // A favorite is the caller's own; what may be saved is the Action's question.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(FavoriteKinds::types())],
            'id' => ['required', 'uuid'],
        ];
    }

    /**
     * The route's own parameters are what is validated.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    public function validationData(): array
    {
        return ['type' => $this->route('type'), 'id' => $this->route('id')];
    }

    public function type(): string
    {
        return is_string($type = $this->route('type')) ? $type : '';
    }

    public function itemId(): string
    {
        return is_string($id = $this->route('id')) ? $id : '';
    }

    /**
     * No body.
     *
     * @return array<string, array<string, string>>
     */
    public function bodyParameters(): array
    {
        return [];
    }
}
