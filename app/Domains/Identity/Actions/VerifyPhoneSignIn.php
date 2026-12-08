<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Data\SignedIn;
use App\Domains\Identity\Drivers\TypedPhoneCodes;
use App\Domains\Identity\Enums\PhonePurpose;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Exceptions\AccountSuspended;
use App\Domains\Identity\Exceptions\PhoneConfirmationUnavailable;
use App\Domains\Identity\Exceptions\PhoneNotAllowed;
use App\Domains\Identity\Exceptions\SignInMethodDisabled;
use App\Domains\Identity\Exceptions\VerificationCodeExpired;
use App\Domains\Identity\Exceptions\VerificationCodeInvalid;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Identity\Support\AccessLog;
use App\Exceptions\DomainException;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Finishes a sign-in with a typed code (the `log` driver, or the static code): the number's open
 * sign-in, its attempts counted, then the account whose confirmed number it is, or a new one, and
 * a token for the device. A suspended account gets nothing.
 */
final readonly class VerifyPhoneSignIn
{
    public function __construct(
        private TypedPhoneCodes $codes,
        private FindOrCreatePhoneAccount $accounts,
        private IssueDeviceToken $tokens,
        private SignInSettings $settings,
        private Config $config,
    ) {}

    /**
     * @throws SignInMethodDisabled
     * @throws VerificationCodeInvalid
     * @throws VerificationCodeExpired
     * @throws AccountSuspended
     * @throws PhoneConfirmationUnavailable
     * @throws PhoneNotAllowed
     */
    public function handle(PhoneNumber $phone, #[\SensitiveParameter] string $code, string $deviceName): SignedIn
    {
        if (! $this->settings->phone) {
            throw new SignInMethodDisabled;
        }

        // A wrong code is answered after the transaction commits, so the attempt it counted stays.
        $result = DB::transaction(function () use ($phone, $code, $deviceName): SignedIn|DomainException {
            $verification = PhoneVerification::query()
                ->open()
                ->where('purpose', PhonePurpose::SignIn)
                ->where('phone', $phone->e164())
                ->whereIn('driver', TypedPhoneCodes::DRIVERS)
                ->latest('id')
                ->lockForUpdate()
                ->first();
            $maxAttempts = $this->config->integer('awez.phone_verification.max_attempts');

            if (! $verification instanceof PhoneVerification || $verification->attempts >= $maxAttempts) {
                return new VerificationCodeExpired;
            }

            if (! $this->codes->matches($verification, $code)) {
                $verification->increment('attempts');

                return new VerificationCodeInvalid($maxAttempts - $verification->attempts);
            }

            $now = CarbonImmutable::instance(Date::now());
            [$user, $isNewUser] = $this->accounts->handle($phone, $now);

            if (! $user->isActive()) {
                return new AccountSuspended;
            }

            $verification->forceFill(['user_id' => $user->getKey(), 'confirmed_at' => $now])->save();

            if ($verification->driver === PhoneVerificationDriver::StaticCode) {
                AccessLog::staticCodeUsed(AccessLog::STATIC_CODE_SIGN_IN, $user, $phone);
            }

            return new SignedIn($user, $this->tokens->handle($user, $deviceName), $isNewUser);
        });

        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }
}
