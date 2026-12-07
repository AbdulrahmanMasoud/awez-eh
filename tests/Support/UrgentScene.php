<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domains\Bookings\Actions\DispatchUrgentBooking;
use App\Domains\Bookings\Enums\UrgentStep;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Identity\Models\User;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Support\Geo\Point;
use Carbon\CarbonImmutable;

/**
 * The scene of the urgent tests: a pin in Sadat City and craftsmen placed north of it by metres.
 */
final class UrgentScene
{
    public const float LAT = 30.3705;

    public const float LNG = 30.5085;

    /** A degree of latitude in metres, near enough for placing craftsmen. */
    private const float METERS_PER_DEGREE = 111_195.0;

    public static function pin(): Point
    {
        return new Point(self::LAT, self::LNG);
    }

    public static function north(int $meters): Point
    {
        return new Point(round(self::LAT + $meters / self::METERS_PER_DEGREE, 6), self::LNG);
    }

    /**
     * A verified, published craftsman of the trade, available now and standing so many metres
     * north of the pin, who works from the pin's neighbourhood and travels 10 km.
     *
     * @param  array<string, mixed>  $state
     */
    public static function craftsman(Trade $trade, int $metersAway, array $state = []): Provider
    {
        return Provider::factory()->published()->verified()->withTrade($trade)->create([
            'location' => self::pin(),
            'service_radius_m' => 10_000,
            'is_available' => true,
            'current_location' => self::north($metersAway),
            'current_location_at' => CarbonImmutable::now(),
            'available_since' => CarbonImmutable::now(),
            ...$state,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function request(Trade $trade): array
    {
        return [
            'trade_id' => $trade->id,
            'lat' => self::LAT,
            'lng' => self::LNG,
            'note' => 'ماسورة المطبخ اتكسرت والمية مغرقة الأرض.',
            'address_note' => 'عمارة 12، الدور التالت، شقة 5',
        ];
    }

    /** What the timed job does when a window ends. */
    public static function advance(Booking|string $booking): UrgentStep
    {
        return resolve(DispatchUrgentBooking::class)->handle($booking instanceof Booking ? $booking->id : $booking);
    }

    /**
     * The ids of the craftsmen asked in a round, nearest first.
     *
     * @return list<string>
     */
    public static function asked(Booking|string $booking, int $round): array
    {
        /** @var list<string> $ids */
        $ids = UrgentDispatch::query()
            ->where('booking_id', $booking instanceof Booking ? $booking->id : $booking)
            ->where('round', $round)
            ->orderBy('distance_m')
            ->pluck('provider_id')
            ->all();

        return $ids;
    }

    /**
     * The kinds of notification an account holds, by name.
     *
     * @return list<string>
     */
    public static function told(User $user): array
    {
        /** @var list<string> $types */
        $types = $user->notifications()->get()->map(fn ($notification): mixed => $notification->data['type'] ?? null)->all();
        // Within a second their order in the table says nothing: by name.
        sort($types);

        return $types;
    }
}
