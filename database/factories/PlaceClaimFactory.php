<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Enums\ClaimStatus;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceClaim;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlaceClaim>
 */
final class PlaceClaimFactory extends Factory
{
    #[\Override]
    protected $model = PlaceClaim::class;

    public function definition(): array
    {
        return [
            'place_id' => Place::factory()->unclaimed()->published(),
            'user_id' => User::factory()->withPhone(),
            'note' => fake()->randomElement(['أنا صاحب المحل ومعايا السجل التجاري.', 'المحل ده بتاعي من خمس سنين.', 'أنا المدير المسؤول عن المكان.']),
        ];
    }

    public function approved(?CarbonImmutable $at = null): static
    {
        return $this->state(['status' => ClaimStatus::Approved, 'decided_at' => $at ?? CarbonImmutable::now(), 'decided_by' => User::factory()]);
    }

    public function rejected(?CarbonImmutable $at = null): static
    {
        return $this->state([
            'status' => ClaimStatus::Rejected,
            'decided_at' => $at ?? CarbonImmutable::now(),
            'decided_by' => User::factory(),
            'rejection_reason' => 'الصورة مش واضحة.',
        ]);
    }
}
