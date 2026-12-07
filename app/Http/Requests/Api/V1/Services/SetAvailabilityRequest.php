<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Services;

use App\Http\OwnProvider;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;

final class SetAvailabilityRequest extends FormRequest
{
    use OwnProvider;

    /** The profile is the caller's own; SetProviderAvailability checks that it may be available. */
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
            'available' => ['required', 'boolean'],
            // Being available says where the craftsman is now.
            'lat' => ['nullable', 'required_if_accepted:available', ...SharedRules::latitude()],
            'lng' => ['nullable', 'required_if_accepted:available', ...SharedRules::longitude()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return SharedRules::attributeNames('services.attributes');
    }

    public function available(): bool
    {
        return $this->boolean('available');
    }

    public function pin(): ?Point
    {
        return $this->available() ? new Point($this->float('lat'), $this->float('lng')) : null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'available' => ['description' => 'true to take urgent jobs now (again: renews it and moves the pin), false to stop.', 'example' => true],
            'lat' => ['description' => 'Where the craftsman is now, with `lng`: required when `available` is true. Kept apart from the profile\'s location, never shown, and forgotten when availability ends.', 'example' => 30.3712],
            'lng' => ['description' => 'With `lat`.', 'example' => 30.5091],
        ];
    }
}
