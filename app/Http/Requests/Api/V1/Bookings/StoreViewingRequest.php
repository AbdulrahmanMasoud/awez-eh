<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Bookings;

use App\Domains\Bookings\Data\NewBooking;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\BookingRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A resident asks to see a property: when, and an optional note.
 */
final class StoreViewingRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    /** Every signed-in resident may ask; BookViewing checks the property, the number and the limits. */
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
        return new NewBooking(
            scheduledAt: BookingRules::parse($this->string('scheduled_at')->toString()),
            note: BookingRules::optional($this->input('note')),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'scheduled_at' => ['description' => 'When, ISO 8601 with an offset or `Z`. Later than now, within 30 days, between 9:00 and 21:00 on Cairo\'s clock (settings).', 'example' => '2026-12-12T15:00:00+02:00'],
            'note' => ['description' => 'Optional, up to 500 characters.', 'example' => 'ممكن المعاينة بعد العصر؟'],
        ];
    }
}
