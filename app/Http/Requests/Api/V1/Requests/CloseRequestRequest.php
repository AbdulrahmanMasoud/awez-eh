<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Requests;

use App\Domains\Requests\Models\ServiceRequest;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The owner closes their request: no body, only the owner (ServiceRequestPolicy::close).
 */
final class CloseRequestRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        // Someone who may read it is refused (403); to anyone else it does not exist (404).
        Gate::authorize('close', $this->content(ServiceRequest::class));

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
