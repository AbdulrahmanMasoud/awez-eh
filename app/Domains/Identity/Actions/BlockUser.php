<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Exceptions\CannotBlock;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;

/**
 * A resident blocks another account: from now on they see nothing it writes, and it can no
 * longer answer their requests, book with them or ask for their number. Blocking twice changes
 * nothing; the blocked account is not told. Nobody blocks themself, the platform or an admin.
 */
final readonly class BlockUser
{
    public function handle(User $blocker, User $blocked): UserBlock
    {
        if ($blocker->is($blocked) || $blocked->isAdmin() || ! $blocked->isActive() || $blocked->email === Config::string('awez.platform_account.email')) {
            throw new CannotBlock;
        }

        // The unique pair makes two calls at once one row, and the second call no error.
        UserBlock::query()->toBase()->insertOrIgnore([
            'id' => new UserBlock()->newUniqueId(),
            'blocker_id' => $blocker->id,
            'blocked_id' => $blocked->id,
            'created_at' => $now = Date::now(),
            'updated_at' => $now,
        ]);

        return UserBlock::query()->where('blocker_id', $blocker->id)->where('blocked_id', $blocked->id)->firstOrFail();
    }
}
