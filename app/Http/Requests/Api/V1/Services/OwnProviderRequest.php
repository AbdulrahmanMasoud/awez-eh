<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Services;

use App\Http\OwnProvider;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The account's own craftsman profile, for the routes under /me/provider that take no body: read
 * it, and its owner's moves (submit, pause, resume, archive). The profile is found from the
 * token's account, never from an id, so it is always the caller's own (invariant 1); an account
 * without one answers 404.
 */
final class OwnProviderRequest extends FormRequest
{
    use OwnProvider;

    public function authorize(): bool
    {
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
