<?php

declare(strict_types=1);

namespace App\Domains\Identity\Drivers;

use App\Domains\Identity\Contracts\PhoneVerifier;
use App\Domains\Identity\Data\PhoneChallenge;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Exceptions\PhoneConfirmationUnavailable;
use App\Domains\Identity\Exceptions\PhoneNotAllowed;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Settings\SignInSettings;
use App\Exceptions\InvalidPhoneNumber;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Until WhatsApp is set up (step 4.5): the resident types the code the owner set in إعدادات
 * الدخول instead of one sent to them. It answers only while the code is set and before its end,
 * and only for a number on the allow-list (or any number, if the owner chose that). Nothing is
 * sent and no code is made: the row counts the start for the rate limits and expires.
 */
final readonly class StaticCodePhoneVerifier implements PhoneVerifier
{
    public function __construct(
        private PhoneCodeIssuer $codes,
        private SignInSettings $settings,
    ) {}

    public function driver(): PhoneVerificationDriver
    {
        return PhoneVerificationDriver::StaticCode;
    }

    public function start(?User $user, ?PhoneNumber $phone, string $ipAddress): PhoneChallenge
    {
        if (! $phone instanceof PhoneNumber) {
            throw new InvalidPhoneNumber;
        }

        if (! $this->settings->staticCodeWorks(CarbonImmutable::instance(Date::now()))) {
            throw new PhoneConfirmationUnavailable;
        }

        if (! $this->settings->staticCodeAllows($phone)) {
            throw new PhoneNotAllowed;
        }

        $verification = $this->codes->open($user, $phone, $this->driver(), $ipAddress);

        return PhoneChallenge::code((int) $this->settings->static_code_length, $verification->expires_at);
    }
}
