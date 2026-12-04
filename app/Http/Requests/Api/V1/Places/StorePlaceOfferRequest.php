<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Places\Data\PlaceOfferData;
use App\Http\OwnPlace;
use App\Http\Validation\PlaceRules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Spatie\LaravelData\Optional;

final class StorePlaceOfferRequest extends FormRequest
{
    use OwnPlace;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = PlaceRules::offer();

        return [
            ...$rules,
            'title' => ['required', ...$rules['title']],
            'starts_at' => ['required', ...$rules['starts_at']],
            // An offer that is already over is not an offer.
            'ends_at' => ['required', ...$rules['ends_at'], 'after:starts_at', 'after:now'],
        ];
    }

    public function toData(): PlaceOfferData
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();
        $sent = fn (string $key): bool => array_key_exists($key, $valid);
        $optional = Optional::create();
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->toString()) : null;
        $moment = fn (string $key): CarbonImmutable => CarbonImmutable::parse($this->string($key)->toString())->utc();

        return new PlaceOfferData(
            title: $sent('title') ? trim($this->string('title')->toString()) : $optional,
            description: $sent('description') ? $text('description') : $optional,
            startsAt: $sent('starts_at') ? $moment('starts_at') : $optional,
            endsAt: $sent('ends_at') ? $moment('ends_at') : $optional,
            photo: $sent('photo') ? $text('photo') : $optional,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'title' => ['description' => 'What the offer is, 2 to 120 characters.', 'example' => 'خصم ١٠٪ على كل الطلبات'],
            'description' => ['description' => 'Optional, up to 1,000 characters.', 'example' => null],
            'starts_at' => ['description' => 'When it starts (ISO 8601, UTC).', 'example' => '2026-12-05T08:00:00Z'],
            'ends_at' => ['description' => 'When it ends: after the start, and not in the past.', 'example' => '2026-12-12T20:00:00Z'],
            'photo' => ['description' => 'The id of one of the owner\'s uploads (POST /uploads).', 'example' => null],
        ];
    }
}
