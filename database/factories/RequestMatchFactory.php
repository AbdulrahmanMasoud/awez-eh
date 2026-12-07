<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Enums\MatchReason;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\ServiceRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RequestMatch>
 */
final class RequestMatchFactory extends Factory
{
    #[\Override]
    protected $model = RequestMatch::class;

    public function definition(): array
    {
        return [
            'request_id' => ServiceRequest::factory(),
            'user_id' => User::factory(),
            'reason' => MatchReason::Provider,
            'matched_at' => CarbonImmutable::now()->startOfSecond(),
            'notified_at' => CarbonImmutable::now()->startOfSecond(),
            'seen_at' => null,
        ];
    }
}
