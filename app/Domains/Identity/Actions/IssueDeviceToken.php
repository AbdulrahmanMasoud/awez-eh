<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Models\User;

/**
 * A device's access token, whichever way it signed in: signing in again under the same device
 * name replaces the old token, and its push token goes with it (device_tokens cascades).
 */
final readonly class IssueDeviceToken
{
    public function handle(User $user, string $deviceName): string
    {
        $user->tokens()->where('name', $deviceName)->delete();

        return $user->createToken($deviceName)->plainTextToken;
    }
}
