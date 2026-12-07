<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Bookings;

use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Media\Models\Media;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Support\ProviderRating;
use App\Http\Resources\V1\Geography\LocationFields;
use App\Http\Resources\V1\Media\MediaResource;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An urgent request as the resident who made it follows it: where it stands, and the offers as
 * they come. Of a craftsman it shows what their public profile shows and how far they are,
 * rounded: never where they are.
 *
 * @property Booking $resource
 */
final class UrgentRequestResource extends JsonResource
{
    /** Distances are shown to the nearest 100 m. */
    public const int DISTANCE_STEP_METERS = 100;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $booking = $this->resource;
        $settings = resolve(UrgentSettings::class);
        $offers = $booking->dispatches->filter(fn (UrgentDispatch $dispatch): bool => $dispatch->isOffer())
            ->sortBy(fn (UrgentDispatch $dispatch): array => [$dispatch->eta_minutes, $dispatch->id]);
        $seeking = $booking->isSeekingCraftsman();

        return [
            'id' => $booking->id,
            'stage' => $this->stage($offers->isNotEmpty()),
            'status' => $booking->status->value,
            'trade' => ['id' => $booking->trade_id, 'name' => $booking->trade?->name],
            'note' => $booking->note,
            'address' => ['note' => $booking->address_note, 'location' => LocationFields::of($booking->location, true)],
            'photos' => MediaResource::listOf($booking, Booking::PHOTOS),
            'round' => $booking->dispatches->max(fn (UrgentDispatch $dispatch): int => $dispatch->round) ?? 0,
            'max_rounds' => $settings->max_rounds,
            'asked' => $booking->dispatches->count(),
            'offers' => $offers->map(fn (UrgentDispatch $dispatch): array => $this->offer($dispatch))->values()->all(),
            // The craftsman chosen: from then on the booking itself (GET /bookings/{id}) says the rest.
            'accepted_provider_id' => $booking->bookable_id,
            'expires_at' => $seeking ? $booking->created_at?->copy()->addMinutes($settings->expire_minutes)->toIso8601ZuluString() : null,
            'allowed_actions' => $seeking ? [BookingMove::Cancel->value] : [],
            'created_at' => $booking->created_at?->toIso8601ZuluString(),
        ];
    }

    public static function roundedDistance(int $meters): int
    {
        return max(self::DISTANCE_STEP_METERS, (int) (round($meters / self::DISTANCE_STEP_METERS) * self::DISTANCE_STEP_METERS));
    }

    /**
     * `searching` while craftsmen are asked, `choosing` once an offer is in, `accepted` when one
     * was chosen, `unanswered` when nobody took it, `cancelled` when the resident withdrew it.
     */
    private function stage(bool $hasOffers): string
    {
        $booking = $this->resource;

        return match (true) {
            $booking->bookable_id !== null => 'accepted',
            $booking->status === BookingStatus::CancelledByResident => 'cancelled',
            $booking->status !== BookingStatus::Requested => 'unanswered',
            $hasOffers => 'choosing',
            default => 'searching',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function offer(UrgentDispatch $dispatch): array
    {
        $provider = $dispatch->provider;
        $price = $dispatch->price;
        $avatar = $provider?->getFirstMedia(Provider::AVATAR);

        return [
            'provider' => $provider instanceof Provider ? [
                'id' => $provider->id,
                'display_name' => $provider->display_name,
                'avatar' => $avatar instanceof Media ? MediaResource::fields($avatar) : null,
                'verified' => $provider->isVerified(),
                'rating' => [
                    'average' => ProviderRating::average($provider->rating_sum, $provider->rating_count),
                    'count' => $provider->rating_count,
                ],
                'jobs_done' => $provider->jobs_done,
                'badges' => $provider->badgeNames(),
            ] : null,
            'eta_minutes' => $dispatch->eta_minutes,
            // Null: the craftsman says the price after seeing the job.
            'price' => $price instanceof Money ? ['amount' => (string) $price->getAmount(), 'currency' => $price->getCurrency()->getCurrencyCode()] : null,
            'distance_m' => self::roundedDistance($dispatch->distance_m),
            'offered_at' => $dispatch->answered_at?->toIso8601ZuluString(),
        ];
    }
}
