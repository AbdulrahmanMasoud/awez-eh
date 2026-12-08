<?php

declare(strict_types=1);

namespace App\Domains\Identity\Drivers;

use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Exceptions\PhoneConfirmationUnavailable;
use App\Domains\Identity\Exceptions\PhoneNotAllowed;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Identity\Support\PhoneCodeHasher;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;

/**
 * Whether a typed code proves an open row: the HMAC of the code the row was issued with, or,
 * with the static code (step 4.5), the owner's code, still set, before its end and for a number
 * it allows. A static code that stopped meanwhile refuses outright, without counting an attempt.
 */
final readonly class TypedPhoneCodes
{
    /** The drivers whose code is typed back (on WhatsApp the sender is the proof). */
    public const array DRIVERS = [PhoneVerificationDriver::Log, PhoneVerificationDriver::StaticCode];

    public function __construct(
        private PhoneCodeHasher $hasher,
        private SignInSettings $settings,
    ) {}

    /**
     * @throws PhoneConfirmationUnavailable
     * @throws PhoneNotAllowed
     */
    public function matches(PhoneVerification $verification, #[\SensitiveParameter] string $code): bool
    {
        if ($verification->driver !== PhoneVerificationDriver::StaticCode) {
            return $verification->code_hash !== null && $this->hasher->matches($code, $verification->code_hash);
        }

        if (! $this->settings->staticCodeWorks(CarbonImmutable::instance(Date::now()))) {
            throw new PhoneConfirmationUnavailable;
        }

        if (! $verification->phone instanceof PhoneNumber || ! $this->settings->staticCodeAllows($verification->phone)) {
            throw new PhoneNotAllowed;
        }

        return Hash::check($code, (string) $this->settings->static_code_hash);
    }
}
