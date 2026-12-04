<?php

declare(strict_types=1);

namespace App\Domains\Services\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Services\Models\Provider;
use App\Support\PhoneNumber;

/**
 * An admin looks at a craftsman's full number. The log says who and when, never the number.
 */
final readonly class RevealProviderOwnerPhone
{
    public const string EVENT = 'phone_revealed';

    public function handle(Provider $provider, User $admin): ?PhoneNumber
    {
        AdminLog::record(self::EVENT, $provider, $admin);

        return $provider->user?->phone;
    }
}
