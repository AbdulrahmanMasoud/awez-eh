<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Drivers;

use App\Domains\Notifications\Contracts\PushDriver;
use App\Domains\Notifications\Data\PushMessage;

/**
 * Push turned off until the Firebase project exists (step 4.5): the notification is already in
 * the database, so the app's notifications screen shows it; nothing leaves us, nothing is logged
 * and no device token is forgotten.
 */
final readonly class NonePushDriver implements PushDriver
{
    public function send(PushMessage $message, array $tokens): array
    {
        return [];
    }
}
