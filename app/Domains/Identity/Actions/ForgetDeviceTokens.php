<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Models\DeviceToken;

/**
 * Deletes push tokens the push service reported as unknown or invalid: the app was removed, or
 * the browser's permission was withdrawn.
 */
final readonly class ForgetDeviceTokens
{
    /**
     * @param  list<string>  $tokens
     */
    public function handle(array $tokens): void
    {
        if ($tokens === []) {
            return;
        }

        DeviceToken::query()->whereIn('token', $tokens)->delete();
    }
}
