<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Enums;

/**
 * How a push leaves us (`AWEZ_PUSH_DRIVER`).
 */
enum PushDriverName: string
{
    /** Written to the `push` log instead of sent: local runs, and until the Firebase project exists. */
    case Log = 'log';
    case Fcm = 'fcm';

    /** Nothing is sent; notifications stay in the app's list. Until the Firebase project exists (step 4.5). */
    case None = 'none';
}
