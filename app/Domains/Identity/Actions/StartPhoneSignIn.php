<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Contracts\PhoneVerifier;
use App\Domains\Identity\Data\PhoneChallenge;
use App\Domains\Identity\Enums\PhonePurpose;
use App\Domains\Identity\Exceptions\PhoneConfirmationUnavailable;
use App\Domains\Identity\Exceptions\PhoneNotAllowed;
use App\Domains\Identity\Exceptions\SignInMethodDisabled;
use App\Domains\Identity\Exceptions\TooManyAttempts;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Identity\Support\PhoneStartLimits;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Starts signing in with a number (step 4.5), through the same driver as confirming one: the
 * number's and the address's rate limits, any open sign-in of the number replaced. Whether the
 * number has an account is not told here, so nobody learns it by asking.
 */
final readonly class StartPhoneSignIn
{
    public function __construct(
        private PhoneVerifier $verifier,
        private PhoneStartLimits $limits,
        private SignInSettings $settings,
    ) {}

    /**
     * @throws SignInMethodDisabled
     * @throws TooManyAttempts
     * @throws PhoneNotAllowed
     * @throws PhoneConfirmationUnavailable
     */
    public function handle(PhoneNumber $phone, string $ipAddress): PhoneChallenge
    {
        if (! $this->settings->phone) {
            throw new SignInMethodDisabled;
        }

        return DB::transaction(function () use ($phone, $ipAddress): PhoneChallenge {
            // One start at a time per number (it has no account row to lock yet).
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['phone-sign-in:'.$phone->e164()]);

            $now = Date::now();
            $this->limits->enforce(null, $phone, $ipAddress, $now);

            PhoneVerification::query()->open($now)
                ->where('purpose', PhonePurpose::SignIn)
                ->where('phone', $phone->e164())
                ->update(['expires_at' => $now]);

            return $this->verifier->start(null, $phone, $ipAddress);
        });
    }
}
