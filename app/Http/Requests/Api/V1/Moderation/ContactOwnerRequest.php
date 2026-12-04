<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Moderation;

use App\Http\RouteContent;
use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Asking how to reach the owner of published content, for every kind: no body. Only published
 * content's owner is reachable; anything else answers 404 (the model's policy, `contact`).
 */
final class ContactOwnerRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        Gate::authorize('contact', $this->boundModel());

        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [];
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
