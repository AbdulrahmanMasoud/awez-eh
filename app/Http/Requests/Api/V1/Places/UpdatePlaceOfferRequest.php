<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Places\Data\PlaceOfferData;
use App\Domains\Places\Models\PlaceOffer;
use App\Http\OwnPlace;
use App\Http\Validation\PlaceRules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Spatie\LaravelData\Optional;

final class UpdatePlaceOfferRequest extends FormRequest
{
    use OwnPlace;

    /**
     * Only the fields sent are checked and changed. The end stays after the start, whichever of
     * the two is sent.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = array_map(fn (array $rules): array => ['sometimes', ...$rules], PlaceRules::offer());
        // Unbound only while the API docs are generated.
        $offer = $this->route('placeOffer');
        $start = $offer instanceof PlaceOffer ? $offer->starts_at->toIso8601String() : null;
        $end = $offer instanceof PlaceOffer ? $offer->ends_at->toIso8601String() : null;

        return [
            ...$rules,
            'title' => ['sometimes', 'required', ...PlaceRules::offer()['title']],
            'starts_at' => ['sometimes', 'required', ...PlaceRules::offer()['starts_at'], ...($this->has('ends_at') || $end === null ? [] : ["before:{$end}"])],
            'ends_at' => ['sometimes', 'required', ...PlaceRules::offer()['ends_at'], $this->has('starts_at') || $start === null ? 'after:starts_at' : "after:{$start}"],
        ];
    }

    public function offer(): PlaceOffer
    {
        return $this->content(PlaceOffer::class);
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
            'title' => ['description' => 'Any field of POST /places/{id}/offers; only those sent change.', 'example' => 'خصم ١٥٪ على كل الطلبات'],
            'ends_at' => ['description' => 'After the start. Ending an offer now is setting its end to now.', 'example' => '2026-12-20T20:00:00Z'],
            'photo' => ['description' => 'An upload\'s id for a new photo, the current photo\'s id to keep it, or null to remove it.', 'example' => null],
        ];
    }
}
