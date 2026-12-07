<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Bookings;

use App\Domains\Bookings\Data\NewBooking;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\BookingRules;
use App\Http\Validation\SharedRules;
use App\Support\Geo\Point;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A resident books a craftsman's visit: when, where (an address, a pin, or both), what for, the
 * price they expect, and the reply to their request it follows, if any.
 */
final class StoreVisitRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    /** Every signed-in resident may book; BookVisit checks the craftsman, the number and the limits. */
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
            'scheduled_at' => BookingRules::time(),
            'note' => BookingRules::note(),
            // The craftsman has to find the place: an address, a pin, or both.
            'address_note' => ['nullable', 'required_without:lat', 'string', 'max:'.NewBooking::ADDRESS_MAX_LENGTH],
            'lat' => ['nullable', 'required_with:lng', ...SharedRules::latitude()],
            'lng' => ['nullable', 'required_with:lat', ...SharedRules::longitude()],
            'estimated_price' => ['nullable', ...SharedRules::pounds()],
            'request_reply_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return BookingRules::attributeNames();
    }

    public function toData(): NewBooking
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();

        return new NewBooking(
            scheduledAt: BookingRules::parse($this->string('scheduled_at')->toString()),
            note: BookingRules::optional($this->input('note')),
            addressNote: BookingRules::optional($this->input('address_note')),
            location: $this->filled('lat') ? new Point($this->float('lat'), $this->float('lng')) : null,
            estimatedPrice: $this->filled('estimated_price') ? SharedRules::money($valid['estimated_price'] ?? null) : null,
            requestReplyId: $this->filled('request_reply_id') ? $this->string('request_reply_id')->toString() : null,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'scheduled_at' => ['description' => 'When, ISO 8601 with an offset or `Z`. Later than now, within 30 days, between 9:00 and 21:00 on Cairo\'s clock (settings).', 'example' => '2026-12-12T15:00:00+02:00'],
            'note' => ['description' => 'What the visit is for. Optional, up to 500 characters.', 'example' => 'تسريب في حوض المطبخ.'],
            'address_note' => ['description' => 'The address in words, up to 255 characters. An address or a pin (`lat` and `lng`): at least one. The craftsman reads both only once they confirm.', 'example' => 'عمارة 12، الدور التالت، شقة 5'],
            'lat' => ['description' => 'The pin, with `lng`: exact, read by the two parties only.', 'example' => 30.3705],
            'lng' => ['description' => 'With `lat`.', 'example' => 30.5085],
            'estimated_price' => ['description' => 'Optional: the price expected, in Egyptian pounds, up to two decimals.', 'example' => '350'],
            'request_reply_id' => ['description' => 'Optional: this craftsman\'s reply to a request of the resident, when the booking follows it.', 'example' => null],
        ];
    }
}
