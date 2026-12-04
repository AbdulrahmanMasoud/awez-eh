<?php

declare(strict_types=1);

namespace App\Http;

use App\Domains\Places\Models\Place;
use App\Http\Validation\PlaceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * For Form Requests on a place's owner routes ({place}, and its items and offers under it): the
 * place, and the rule that only its owner passes. Someone else's unpublished place answers 404, a
 * published one 403 (PlacePolicy::update).
 *
 * @phpstan-require-extends FormRequest
 */
trait OwnPlace
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        Gate::authorize('update', $this->place());

        return true;
    }

    public function place(): Place
    {
        return $this->content(Place::class);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return PlaceRules::attributeNames();
    }
}
