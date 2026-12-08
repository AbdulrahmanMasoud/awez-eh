<?php

declare(strict_types=1);

namespace App\Domains\Identity\Support;

use App\Domains\Identity\Models\User;
use App\Support\PhoneNumber;
use Spatie\Activitylog\Contracts\Activity;

/**
 * Who got in through the static code (step 4.5), and when it ended: anyone who knows the code
 * can sign in as a number it allows, so every use is written down. The number is masked, as
 * everywhere; the code never appears.
 */
final class AccessLog
{
    public const string NAME = 'access';

    public const string STATIC_CODE_SIGN_IN = 'static_code_sign_in';

    public const string STATIC_CODE_CONFIRMATION = 'static_code_confirmation';

    public const string STATIC_CODE_ENDED = 'static_code_ended';

    public static function staticCodeUsed(string $event, User $user, PhoneNumber $phone): ?Activity
    {
        return activity(self::NAME)
            ->performedOn($user)
            ->causedBy($user)
            ->event($event)
            ->withProperties(['phone' => $phone->mask()])
            ->log($event);
    }

    /** By the scheduled job: no admin caused it. */
    public static function staticCodeEnded(string $until): ?Activity
    {
        return activity(self::NAME)
            ->event(self::STATIC_CODE_ENDED)
            ->withProperties(['settings' => 'sign_in', 'until' => $until])
            ->log(self::STATIC_CODE_ENDED);
    }
}
