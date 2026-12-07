<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Places\Data\PlaceChanges;
use App\Http\OwnPlace;
use App\Http\Validation\PlaceRules;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;
use Spatie\LaravelData\Optional;

final class UpdatePlaceRequest extends FormRequest
{
    use OwnPlace;

    /**
     * Only the fields sent are checked and changed.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $fields = array_map(fn (array $rules): array => ['sometimes', ...$rules], PlaceRules::fields());

        return [
            ...$fields,
            'name' => ['sometimes', 'required', ...PlaceRules::fields()['name']],
            'category_id' => ['sometimes', 'required', ...PlaceRules::fields()['category_id']],
            'district_id' => ['sometimes', 'required', ...PlaceRules::fields()['district_id']],
            // Without `sometimes`: it would skip the pair's rule when one of the two is missing.
            'lat' => ['required_with:lng', ...PlaceRules::fields()['lat']],
            'lng' => ['required_with:lat', ...PlaceRules::fields()['lng']],
        ];
    }

    public function toData(): PlaceChanges
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();
        $sent = fn (string $key): bool => array_key_exists($key, $valid);
        $optional = Optional::create();
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->toString()) : null;

        return new PlaceChanges(
            name: $sent('name') ? trim($this->string('name')->toString()) : $optional,
            description: $sent('description') ? $text('description') : $optional,
            categoryId: $sent('category_id') ? $this->string('category_id')->toString() : $optional,
            districtId: $sent('district_id') ? $this->string('district_id')->toString() : $optional,
            addressNote: $sent('address_note') ? $text('address_note') : $optional,
            location: $sent('lat') ? new Point($this->float('lat'), $this->float('lng')) : $optional,
            phone: $sent('phone') ? PlaceRules::phoneNumber($valid['phone'], landlines: true) : $optional,
            whatsapp: $sent('whatsapp') ? PlaceRules::phoneNumber($valid['whatsapp'], landlines: false) : $optional,
            delivers: $sent('delivers') ? $this->boolean('delivers') : $optional,
            logo: $sent('logo') ? $text('logo') : $optional,
            cover: $sent('cover') ? $text('cover') : $optional,
            photos: $sent('photos') ? SharedRules::strings($this->array('photos')) : $optional,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'name' => ['description' => 'Any field of POST /places but `hours` and `submit`; only those sent change. The name, the description, the category, the district, the address and the pin send a published place back to review.', 'example' => 'صيدلية الشفاء الجديدة'],
            'phone' => ['description' => 'The phone, the WhatsApp number and `delivers` keep a published place public.', 'example' => '0482601234'],
            'logo' => ['description' => 'An upload\'s id for a new logo (back to review), the current logo\'s id to keep it, or null to remove it. The same for `cover`.', 'example' => null],
            'photos' => ['description' => 'The whole ordered list: ids of photos it keeps and of uploads to add. A photo left out is removed. A new photo sends a published place back to review.', 'example' => []],
        ];
    }
}
