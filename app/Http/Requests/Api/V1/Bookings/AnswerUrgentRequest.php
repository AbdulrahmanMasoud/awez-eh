<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Bookings;

use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Settings\UrgentSettings;
use App\Http\RouteContent;
use App\Http\SignedInRequest;
use App\Http\Validation\BookingRules;
use App\Http\Validation\SharedRules;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A craftsman's answer to an urgent request they were asked about. The offer's fields are read
 * by the `offer` route only; `decline` has no body.
 */
final class AnswerUrgentRequest extends FormRequest
{
    use RouteContent;
    use SignedInRequest;

    /**
     * Only a craftsman who was asked: their own row of the request is what the policy answers
     * for. To anyone else the request does not exist.
     */
    public function authorize(): bool
    {
        $booking = $this->content(Booking::class);
        $dispatch = UrgentDispatch::query()
            ->where('booking_id', $booking->id)
            ->whereRelation('provider', 'user_id', $this->account()->id)
            ->first() ?? throw new ModelNotFoundException()->setModel(Booking::class, [$booking->id]);

        Gate::authorize('update', $dispatch);

        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        if (! $this->routeIs('api.v1.urgent.offer')) {
            return [];
        }

        $settings = resolve(UrgentSettings::class);

        return [
            'eta_minutes' => ['required', 'integer', "between:{$settings->min_eta_minutes},{$settings->max_eta_minutes}"],
            // Left out: the price is said after seeing the job.
            'price' => ['nullable', ...SharedRules::pounds()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return BookingRules::attributeNames();
    }

    public function etaMinutes(): int
    {
        return $this->integer('eta_minutes');
    }

    public function price(): ?Money
    {
        /** @var array<string, mixed> $valid */
        $valid = $this->validated();

        return $this->filled('price') ? SharedRules::money($valid['price'] ?? null) : null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        if (! $this->routeIs('api.v1.urgent.offer')) {
            return [];
        }

        return [
            'eta_minutes' => ['description' => 'In how many minutes the craftsman would arrive: 10 to 90 (settings).', 'example' => 25],
            'price' => ['description' => 'In Egyptian pounds, up to two decimals. Left out: the price is said after inspection.', 'example' => '300'],
        ];
    }
}
