<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Contracts\PhoneVerifier;
use App\Domains\Identity\Data\PhoneChallenge;
use App\Domains\Identity\Exceptions\PhoneTaken;
use App\Domains\Identity\Exceptions\TooManyAttempts;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\PhoneStartLimits;
use App\Exceptions\InvalidPhoneNumber;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Starts confirming a number: refused if another account has confirmed it or a rate limit is
 * reached (per number, per user, per address), and any open confirmation of the user's is
 * replaced. The rate limits count the rows themselves, so a replaced start still counts.
 */
final readonly class StartPhoneVerification
{
    public function __construct(
        private PhoneVerifier $verifier,
        private PhoneStartLimits $limits,
    ) {}

    /**
     * @param  PhoneNumber|null  $phone  None when the driver confirms whatever number sends the code.
     *
     * @throws PhoneTaken
     * @throws TooManyAttempts
     * @throws InvalidPhoneNumber
     */
    public function handle(User $user, ?PhoneNumber $phone, string $ipAddress): PhoneChallenge
    {
        return DB::transaction(function () use ($user, $phone, $ipAddress): PhoneChallenge {
            // One start at a time per user, so two at once cannot both slip under a limit.
            User::query()->whereKey($user->getKey())->lockForUpdate()->value('id');

            if ($phone instanceof PhoneNumber && User::query()->where('phone', $phone->e164())->whereKeyNot($user->getKey())->exists()) {
                throw new PhoneTaken;
            }

            $now = Date::now();
            $this->limits->enforce($user, $phone, $ipAddress, $now);

            $user->phoneVerifications()->open($now)->update(['expires_at' => $now]);

            return $this->verifier->start($user, $phone, $ipAddress);
        });
    }
}
