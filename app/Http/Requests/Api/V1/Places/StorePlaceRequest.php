<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Places;

use App\Domains\Places\Data\NewPlace;
use App\Http\SignedInRequest;
use App\Http\Validation\PlaceRules;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;

final class StorePlaceRequest extends FormRequest
{
    use SignedInRequest;

    /** Every signed-in resident may add their place; the Action checks the confirmed number. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $fields = PlaceRules::fields();

        foreach (['name', 'category_id', 'district_id', 'lat', 'lng'] as $name) {
            $fields[$name] = ['required', ...$fields[$name]];
        }

        return [
            ...$fields,
            ...PlaceRules::hours('nullable'),
            'submit' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return PlaceRules::attributeNames();
    }

    public function toData(): NewPlace
    {
        return new NewPlace(
            name: trim($this->string('name')->toString()),
            description: $this->filled('description') ? trim($this->string('description')->toString()) : null,
            categoryId: $this->string('category_id')->toString(),
            districtId: $this->string('district_id')->toString(),
            addressNote: $this->filled('address_note') ? trim($this->string('address_note')->toString()) : null,
            location: new Point($this->float('lat'), $this->float('lng')),
            phone: PlaceRules::phoneNumber($this->input('phone'), landlines: true),
            whatsapp: PlaceRules::phoneNumber($this->input('whatsapp'), landlines: false),
            delivers: $this->boolean('delivers'),
            logo: $this->filled('logo') ? $this->string('logo')->toString() : null,
            cover: $this->filled('cover') ? $this->string('cover')->toString() : null,
            photos: SharedRules::strings($this->array('photos')),
            hours: PlaceRules::shifts($this->array('hours')),
            submit: $this->boolean('submit'),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'name' => ['description' => 'The place\'s name, 2 to 120 characters.', 'example' => 'صيدلية الشفاء'],
            'description' => ['description' => 'Optional, up to 2,000 characters.', 'example' => 'صيدلية ومستلزمات طبية، توصيل لكل مناطق المدينة.'],
            'category_id' => ['description' => 'A category or a subcategory of GET /places/options.', 'example' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02'],
            'district_id' => ['description' => 'One of the districts (GET /places/options).', 'example' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'],
            'address_note' => ['description' => 'Optional landmark for visitors.', 'example' => 'بجوار البنك الأهلي'],
            'lat' => ['description' => 'The pin on the map. A place\'s address is public: residents see it exactly.', 'example' => 30.3705],
            'lng' => ['description' => 'The pin on the map.', 'example' => 30.5085],
            'phone' => ['description' => 'The place\'s public number, a mobile or a landline. Residents see it directly.', 'example' => '0482601234'],
            'whatsapp' => ['description' => 'The place\'s WhatsApp number, a mobile. Residents see it directly.', 'example' => '01012345678'],
            'delivers' => ['description' => 'Defaults to false.', 'example' => true],
            'logo' => ['description' => 'The id of one of the resident\'s uploads (POST /uploads).', 'example' => null],
            'cover' => ['description' => 'The id of one of the resident\'s uploads.', 'example' => null],
            'photos' => ['description' => 'Ids of the resident\'s uploads, in order. Up to the photo limit.', 'example' => []],
            'hours' => ['description' => 'The week\'s shifts. A closing time not later than the opening time is on the next day; the same time twice is 24 hours. Shifts may not overlap.', 'example' => [['weekday' => 0, 'opens_at' => '09:00', 'closes_at' => '23:00']]],
            'hours[].weekday' => ['description' => '0 is Sunday, 6 is Saturday.', 'example' => 0],
            'hours[].opens_at' => ['description' => 'Cairo time, `HH:MM`.', 'example' => '09:00'],
            'hours[].closes_at' => ['description' => 'Cairo time, `HH:MM`.', 'example' => '23:00'],
            'submit' => ['description' => 'true sends it to review now; otherwise it is a draft.', 'example' => true],
        ];
    }
}
