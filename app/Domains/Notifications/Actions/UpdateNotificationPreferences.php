<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Models\NotificationMute;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An account turns the push of some groups on or off. A group that is not named keeps what it
 * had. Notifications are written to the database whatever is chosen here.
 */
final readonly class UpdateNotificationPreferences
{
    /**
     * @param  array<string, bool>  $push  by group: true for on, false for muted
     */
    public function handle(User $user, array $push): void
    {
        $now = Date::now();

        DB::transaction(function () use ($user, $push, $now): void {
            foreach ($push as $name => $on) {
                $group = NotificationGroup::from($name);

                if ($on) {
                    NotificationMute::query()->whereBelongsTo($user)->where('group', $group)->delete();

                    continue;
                }

                // One row per account and group, whatever two requests at once do.
                NotificationMute::query()->upsert(
                    [['id' => (string) Str::uuid7(), 'user_id' => $user->id, 'group' => $group->value, 'created_at' => $now, 'updated_at' => $now]],
                    ['user_id', 'group'],
                    ['updated_at'],
                );
            }
        });
    }
}
