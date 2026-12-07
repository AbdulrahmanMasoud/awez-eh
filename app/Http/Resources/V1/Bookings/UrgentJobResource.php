<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Bookings;

use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Support\UrgentRounds;
use App\Http\Resources\V1\Geography\LocationFields;
use App\Http\Resources\V1\Media\MediaResource;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;

/**
 * An urgent request as a craftsman who was asked about it sees it: the trade, what the resident
 * wrote and showed, about where it is (rounded to about 100 m) and how far, and until when they
 * may answer. Who asks and the exact address come with the booking, once they are chosen.
 *
 * @property UrgentDispatch $resource
 */
final class UrgentJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $dispatch = $this->resource;
        $booking = $dispatch->booking;
        $price = $dispatch->price;
        $until = resolve(UrgentRounds::class)->windowEndsAt($dispatch->notified_at);

        return [
            'booking_id' => $dispatch->booking_id,
            'state' => $this->state($until),
            'trade' => ['id' => $booking?->trade_id, 'name' => $booking?->trade?->name],
            'note' => $booking?->note,
            'photos' => $booking instanceof Booking ? MediaResource::listOf($booking, Booking::PHOTOS) : [],
            'area' => LocationFields::of($booking?->location, false),
            'distance_m' => UrgentRequestResource::roundedDistance($dispatch->distance_m),
            'round' => $dispatch->round,
            'asked_at' => $dispatch->notified_at->toIso8601ZuluString(),
            'answer_until' => $until->toIso8601ZuluString(),
            'eta_minutes' => $dispatch->eta_minutes,
            'price' => $price instanceof Money ? ['amount' => (string) $price->getAmount(), 'currency' => $price->getCurrency()->getCurrencyCode()] : null,
            'allowed_actions' => $this->state($until) === 'waiting' ? ['offer', 'decline'] : [],
        ];
    }

    /**
     * `waiting` for this craftsman's answer, `offered`, `declined`, `missed` (the window passed),
     * `accepted` (the resident chose them), `taken` (another was chosen) or `closed` (cancelled,
     * or nobody was chosen).
     */
    private function state(CarbonImmutable $until): string
    {
        $dispatch = $this->resource;
        $booking = $dispatch->booking;

        return match (true) {
            $dispatch->accepted_at !== null => 'accepted',
            $booking?->bookable_id !== null => 'taken',
            $dispatch->answer === UrgentAnswer::Decline => 'declined',
            ! $booking?->isSeekingCraftsman() => 'closed',
            $dispatch->answer === UrgentAnswer::Offer => 'offered',
            $dispatch->answer === UrgentAnswer::Timeout, $until->lessThanOrEqualTo(Date::now()) => 'missed',
            default => 'waiting',
        };
    }
}
