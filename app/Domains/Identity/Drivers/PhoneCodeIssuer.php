<?php

declare(strict_types=1);

namespace App\Domains\Identity\Drivers;

use App\Domains\Identity\Data\IssuedPhoneCode;
use App\Domains\Identity\Enums\PhonePurpose;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\PhoneCodeHasher;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Date;

/**
 * Opens a confirmation, or a sign-in with no account yet (step 4.5): a random code, of which only
 * the HMAC is stored. Drivers decide how the code reaches the resident, or the resident reaches us
 * with it. The static code has no code of its own: its row only counts and expires.
 */
final readonly class PhoneCodeIssuer
{
    public function __construct(
        private PhoneCodeHasher $hasher,
        private int $codeLength,
        private int $expiresMinutes,
    ) {}

    /**
     * @param  User|null  $user  None for a sign-in: the account is found or made once it succeeds.
     */
    public function issue(?User $user, ?PhoneNumber $phone, PhoneVerificationDriver $driver, string $ipAddress): IssuedPhoneCode
    {
        $code = $driver === PhoneVerificationDriver::WhatsappInbound ? $this->codeNoOpenConfirmationHas() : $this->code();

        return new IssuedPhoneCode($this->open($user, $phone, $driver, $ipAddress, $this->hasher->hash($code)), $code, $this->codeLength);
    }

    /**
     * A row for a code the resident already knows (the static code): counted and expiring like
     * any other, holding no code.
     */
    public function open(?User $user, ?PhoneNumber $phone, PhoneVerificationDriver $driver, string $ipAddress, ?string $codeHash = null): PhoneVerification
    {
        $verification = new PhoneVerification([
            'phone' => $phone,
            'driver' => $driver,
            'purpose' => $user instanceof User ? PhonePurpose::Confirm : PhonePurpose::SignIn,
            'code_hash' => $codeHash,
            'expires_at' => Date::now()->addMinutes($this->expiresMinutes),
            'ip_address' => $ipAddress,
        ]);
        $verification->forceFill(['user_id' => $user?->getKey()])->save();

        return $verification;
    }

    private function code(): string
    {
        // random_int is a CSPRNG; padding keeps codes like 004215 at full length.
        return str_pad((string) random_int(0, 10 ** $this->codeLength - 1), $this->codeLength, '0', STR_PAD_LEFT);
    }

    /**
     * On WhatsApp the code alone finds the confirmation, so two open ones never share a code.
     */
    private function codeNoOpenConfirmationHas(): string
    {
        do {
            $code = $this->code();
            $taken = PhoneVerification::query()
                ->open()
                ->where('driver', PhoneVerificationDriver::WhatsappInbound)
                ->where('code_hash', $this->hasher->hash($code))
                ->exists();
        } while ($taken);

        return $code;
    }
}
