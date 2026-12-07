<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Services\Models\Provider;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UrgentDispatch>
 */
final class UrgentDispatchFactory extends Factory
{
    #[\Override]
    protected $model = UrgentDispatch::class;

    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory()->urgent(),
            'provider_id' => Provider::factory()->published(),
            'round' => 1,
            'distance_m' => fake()->numberBetween(200, 6000),
            'notified_at' => CarbonImmutable::now(),
            'answered_at' => null,
            'answer' => null,
            'eta_minutes' => null,
            'price' => null,
        ];
    }

    /** An offer to arrive in so many minutes; no price means "after inspection". */
    public function offer(int $etaMinutes = 20, ?int $piasters = null): static
    {
        return $this->state([
            'answer' => UrgentAnswer::Offer,
            'answered_at' => CarbonImmutable::now(),
            'eta_minutes' => $etaMinutes,
            'price' => $piasters === null ? null : Money::ofMinor($piasters, 'EGP'),
        ]);
    }

    public function answered(UrgentAnswer $answer): static
    {
        return $answer === UrgentAnswer::Offer ? $this->offer() : $this->state(['answer' => $answer, 'answered_at' => CarbonImmutable::now()]);
    }
}
