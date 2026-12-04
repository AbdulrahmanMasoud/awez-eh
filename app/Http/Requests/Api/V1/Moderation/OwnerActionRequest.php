<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Moderation;

use App\Http\RouteContent;
use App\Http\SignedInRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * An owner's move on their moderated content (submit, pause, resume, sold, rented, archive), for
 * every kind whose route binds its model: no body, only the owner (the model's policy, `update`).
 * Whether the move is allowed now is the Action's (ContentStatusMachine).
 */
final class OwnerActionRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        // Someone else's unpublished content answers 404, published 403 (AnswersForModeratedContent).
        Gate::authorize('update', $this->boundModel());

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
