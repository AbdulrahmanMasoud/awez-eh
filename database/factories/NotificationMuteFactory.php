<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Models\User;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Models\NotificationMute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationMute>
 */
final class NotificationMuteFactory extends Factory
{
    #[\Override]
    protected $model = NotificationMute::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'group' => NotificationGroup::Bookings,
        ];
    }
}
