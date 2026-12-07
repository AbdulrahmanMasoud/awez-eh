<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Models\User;

/**
 * A resident lifts a block. Lifting one that is not there changes nothing.
 */
final readonly class UnblockUser
{
    public function handle(User $blocker, string $blockedId): void
    {
        $blocker->blocks()->where('blocked_id', $blockedId)->delete();
    }
}
