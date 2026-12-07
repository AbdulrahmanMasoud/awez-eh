<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Exceptions\PhoneTaken;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * An admin confirms an account's number by hand, for a resident the code does not reach: the
 * admin checked the number another way (a call, the office). The log says who, when and why,
 * never the number.
 */
final readonly class ConfirmPhoneAsAdmin
{
    public const string EVENT = 'phone_confirmed';

    /**
     * @throws PhoneTaken
     */
    public function handle(User $user, User $admin, PhoneNumber $phone, string $reason): User
    {
        return DB::transaction(function () use ($user, $admin, $phone, $reason): User {
            if (User::query()->where('phone', $phone->e164())->whereKeyNot($user->getKey())->exists()) {
                throw new PhoneTaken;
            }

            try {
                $user->forceFill(['phone' => $phone, 'phone_verified_at' => Date::now()])->save();
            } catch (UniqueConstraintViolationException $exception) {
                // Confirmed by another account between the check and now: the index is the last guard.
                throw new PhoneTaken($exception);
            }

            AdminLog::record(self::EVENT, $user, $admin, $reason);

            return $user;
        });
    }
}
