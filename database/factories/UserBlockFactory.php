<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserBlock>
 */
final class UserBlockFactory extends Factory
{
    #[\Override]
    protected $model = UserBlock::class;

    public function definition(): array
    {
        return [
            'blocker_id' => User::factory(),
            'blocked_id' => User::factory(),
        ];
    }

    public function between(User $blocker, User $blocked): static
    {
        return $this->state(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id]);
    }
}
