<?php

declare(strict_types=1);

namespace App\Domains\Places\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Places\Models\Place;
use App\Support\PhoneNumber;

/**
 * An admin looks at the full number of a place's owner (their own, not the place's public one).
 * The log says who and when, never the number.
 */
final readonly class RevealPlaceOwnerPhone
{
    public const string EVENT = 'phone_revealed';

    public function handle(Place $place, User $admin): ?PhoneNumber
    {
        AdminLog::record(self::EVENT, $place, $admin);

        return $place->user?->phone;
    }
}
