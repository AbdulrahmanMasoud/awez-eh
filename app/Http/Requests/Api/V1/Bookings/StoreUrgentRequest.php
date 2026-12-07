<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Bookings;

use App\Domains\Bookings\Data\NewBooking;
use App\Domains\Bookings\Data\NewUrgentRequest;
use App\Http\SignedInRequest;
use App\Http\Validation\BookingRules;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreUrgentRequest extends FormRequest
{
    use SignedInRequest;

    /** Every signed-in resident may ask; RequestUrgentVisit checks the number and the limits. */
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
            'trade_id' => ['required', 'uuid', Rule::exists('trades', 'id')->where('is_active', true)],
            // The nearest craftsmen are found from the pin: an urgent request always has one.
            'lat' => ['required', ...SharedRules::latitude()],
            'lng' => ['required', ...SharedRules::longitude()],
            'note' => BookingRules::note(),
            'address_note' => ['nullable', 'string', 'max:'.NewBooking::ADDRESS_MAX_LENGTH],
            'photos' => ['array'],
            'photos.*' => ['string', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return BookingRules::attributeNames();
    }

    public function toData(): NewUrgentRequest
    {
        return new NewUrgentRequest(
            tradeId: $this->string('trade_id')->toString(),
            location: new Point($this->float('lat'), $this->float('lng')),
            note: BookingRules::optional($this->input('note')),
            addressNote: BookingRules::optional($this->input('address_note')),
            photos: SharedRules::strings($this->array('photos')),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'trade_id' => ['description' => 'The trade needed (GET /services/options).', 'example' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'],
            'lat' => ['description' => 'Where the craftsman should come, with `lng`. The craftsmen asked see it rounded to about 100 m; the one chosen reads it exactly.', 'example' => 30.3705],
            'lng' => ['description' => 'With `lat`.', 'example' => 30.5085],
            'note' => ['description' => 'What is wrong. Optional, up to 500 characters.', 'example' => 'ماسورة المطبخ اتكسرت والمية مغرقة الأرض.'],
            'address_note' => ['description' => 'The address in words, up to 255 characters. Optional; only the craftsman chosen reads it.', 'example' => 'عمارة 12، الدور التالت، شقة 5'],
            'photos' => ['description' => 'Ids of the resident\'s uploads (POST /uploads), in order. Up to 3.', 'example' => []],
        ];
    }
}
