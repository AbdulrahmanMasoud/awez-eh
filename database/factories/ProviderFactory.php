<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Carbon\CarbonImmutable;
use Database\Factories\Concerns\HasModerationStates;
use Database\Factories\Support\ArabicNames;
use Database\Factories\Support\SadatCity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Provider>
 */
final class ProviderFactory extends Factory
{
    use HasModerationStates;

    #[\Override]
    protected $model = Provider::class;

    public function definition(): array
    {
        $years = fake()->numberBetween(2, 30);

        return [
            'user_id' => User::factory()->withPhone(),
            'display_name' => 'الأسطى '.ArabicNames::craftsman($this->faker),
            'bio' => fake()->optional(0.85)->randomElement([
                "خبرة {$years} سنة في مدينة السادات والمدن القريبة. شغل نضيف ومواعيد مظبوطة.",
                "شغال في المهنة من {$years} سنة. المعاينة مجانًا داخل المدينة.",
                'متاح أيام الجمعة والإجازات. الضمان على الشغل شهر.',
                'بشتغل بخامات أصلية، والفاتورة بالتفصيل قبل البدء.',
            ]),
            'city_id' => City::factory(),
            'district_id' => fn (array $attributes): DistrictFactory => District::factory()->state(['city_id' => $attributes['city_id']]),
            'location' => SadatCity::randomPoint($this->faker),
            'service_radius_m' => fake()->numberBetween(3, 15) * 1000,
            'years_experience' => $years,
            'verification' => ProviderVerification::Unverified,
            'verified_at' => null,
            // Off until craftsman mode (step 4.2).
            'is_available' => false,
        ];
    }

    /**
     * With a primary trade (a new one unless given), as every profile made through the API has.
     */
    public function withTrade(?Trade $trade = null): static
    {
        return $this->afterCreating(function (Provider $provider) use ($trade): void {
            $provider->trades()->attach($trade ?? Trade::factory()->create(), ['is_primary' => true]);
            // A craftsman is searched by the trade's name, as SetProviderTrades leaves it.
            $provider->syncSearchText();
        });
    }

    /**
     * With reviews adding up to these stars.
     */
    public function rated(int $stars, int $reviews): static
    {
        return $this->state(fn (): array => ['rating_sum' => $stars, 'rating_count' => $reviews]);
    }

    /**
     * Asked for the verified badge, not decided yet.
     */
    public function verificationPending(): static
    {
        return $this->state(fn (): array => [
            'verification' => ProviderVerification::Pending,
            'verification_requested_at' => CarbonImmutable::now()->subHours(fake()->numberBetween(1, 72)),
        ]);
    }

    public function verified(): static
    {
        return $this->state(fn (): array => [
            'verification' => ProviderVerification::Verified,
            'verified_at' => $decided = CarbonImmutable::now()->subDays(fake()->numberBetween(1, 120))->startOfMinute(),
            'verification_requested_at' => $decided->subDay(),
            'verification_decided_at' => $decided,
        ]);
    }
}
