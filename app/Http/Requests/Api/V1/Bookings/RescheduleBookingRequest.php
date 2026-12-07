<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Bookings;

use App\Domains\Bookings\Data\NewBooking;
use App\Domains\Bookings\Models\Booking;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\BookingRules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * One of a booking's two parties gives it a new time, with a reason.
 */
final class RescheduleBookingRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    public function authorize(): bool
    {
        Gate::authorize('update', $this->content(Booking::class));

        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'scheduled_at' => BookingRules::time(),
            'reason' => ['required', 'string', 'min:'.BookingRules::MIN_REASON, 'max:'.NewBooking::NOTE_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return BookingRules::attributeNames();
    }

    public function time(): CarbonImmutable
    {
        return BookingRules::parse($this->string('scheduled_at')->toString());
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'scheduled_at' => ['description' => 'The new time, under the same rules as a new booking\'s.', 'example' => '2026-12-13T17:00:00+02:00'],
            'reason' => ['description' => 'Why, 3 to 500 characters: the other party reads it.', 'example' => 'عندي شغل في الميعاد ده.'],
        ];
    }
}
