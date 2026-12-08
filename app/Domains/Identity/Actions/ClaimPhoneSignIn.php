<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Data\SignedIn;
use App\Domains\Identity\Enums\PhonePurpose;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Exceptions\AccountSuspended;
use App\Domains\Identity\Exceptions\SignInMethodDisabled;
use App\Domains\Identity\Exceptions\VerificationCodeExpired;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Settings\SignInSettings;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The app's poll of a WhatsApp sign-in (step 4.5): nothing while the code has not arrived, then
 * the device's token, once only, while the challenge lives. HandleWhatsappEvent proved the number
 * and chose the account; this only hands the token out.
 */
final readonly class ClaimPhoneSignIn
{
    public function __construct(
        private IssueDeviceToken $tokens,
        private SignInSettings $settings,
    ) {}

    /**
     * @return SignedIn|PhoneVerification The token, or the challenge still waiting for the code.
     *
     * @throws ModelNotFoundException Not a WhatsApp sign-in.
     * @throws VerificationCodeExpired Expired, or its token already handed out.
     * @throws SignInMethodDisabled
     * @throws AccountSuspended
     */
    public function handle(string $challengeId, string $deviceName): SignedIn|PhoneVerification
    {
        if (! $this->settings->phone) {
            throw new SignInMethodDisabled;
        }

        return DB::transaction(function () use ($challengeId, $deviceName): SignedIn|PhoneVerification {
            $verification = PhoneVerification::query()
                ->whereKey($challengeId)
                ->where('purpose', PhonePurpose::SignIn)
                ->where('driver', PhoneVerificationDriver::WhatsappInbound)
                ->lockForUpdate()
                ->firstOrFail();

            if ($verification->signed_in_at !== null || $verification->expires_at->lessThanOrEqualTo(Date::now())) {
                throw new VerificationCodeExpired;
            }

            $user = $verification->user;

            $confirmedAt = $verification->confirmed_at;

            if ($confirmedAt === null || ! $user instanceof User) {
                return $verification;
            }

            if (! $user->isActive()) {
                throw new AccountSuspended;
            }

            $verification->forceFill(['signed_in_at' => Date::now()])->save();

            // Made by this sign-in, when the code arrived.
            $isNewUser = $user->created_at !== null && $user->created_at->greaterThanOrEqualTo($confirmedAt);

            return new SignedIn($user, $this->tokens->handle($user, $deviceName), $isNewUser);
        });
    }
}
