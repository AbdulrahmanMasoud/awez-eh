<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Notifications\Enums\NotificationGroup;
use App\Domains\Notifications\Policies\NotificationMutePolicy;
use Database\Factories\NotificationMuteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A group of notifications whose push an account turned off. No row means push is on.
 *
 * @property NotificationGroup $group
 */
#[Fillable([])]
#[UseFactory(NotificationMuteFactory::class)]
#[UsePolicy(NotificationMutePolicy::class)]
final class NotificationMute extends Model
{
    /** @use HasFactory<NotificationMuteFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['group' => NotificationGroup::class];
    }
}
