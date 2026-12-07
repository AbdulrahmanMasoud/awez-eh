<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Bookings;

use App\Domains\Bookings\Models\Booking;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\BookingRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * One of a booking's two parties moves it: an optional note, kept on the timeline. To anyone
 * else the booking does not exist (BookingPolicy::update).
 */
final class MoveBookingRequest extends FormRequest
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
        return ['note' => BookingRules::note()];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return BookingRules::attributeNames();
    }

    public function note(): ?string
    {
        return BookingRules::optional($this->input('note'));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'note' => ['description' => 'Optional, up to 500 characters: why, kept on the timeline and read by the other party.', 'example' => null],
        ];
    }
}
