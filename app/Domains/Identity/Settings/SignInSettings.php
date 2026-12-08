<?php

declare(strict_types=1);

namespace App\Domains\Identity\Settings;

use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Support\Deploy\LaunchSwitches;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Spatie\LaravelSettings\Settings;

/**
 * إعدادات الدخول (step 4.5): which ways to sign in are on, and how a number is confirmed. The
 * static code lets anyone who knows it in as a number it allows, so it has an allow-list (or,
 * chosen explicitly, any number) and an end date; the code is kept only as a hash.
 */
final class SignInSettings extends Settings
{
    public bool $google;

    public bool $apple;

    public bool $phone;

    /** `whatsapp_inbound` or `static_code` (PhoneVerificationDriver). */
    public string $confirmation;

    /** Hash::make of the code the owner set; null while none is. */
    public ?string $static_code_hash = null;

    /** How many digits the app asks for. */
    public ?int $static_code_length = null;

    /** @var list<string> E.164 numbers the static code lets in. */
    public array $static_code_numbers;

    /** Any number may use the code: the owner chose it, with a warning. */
    public bool $static_code_any_number;

    /** When the code stops working (ISO 8601, UTC); a scheduled job then clears it. */
    public ?string $static_code_until = null;

    public static function group(): string
    {
        return 'sign_in';
    }

    public function confirmationDriver(): PhoneVerificationDriver
    {
        return PhoneVerificationDriver::tryFrom($this->confirmation) ?? PhoneVerificationDriver::StaticCode;
    }

    public function staticCodeUntil(): ?CarbonImmutable
    {
        return $this->static_code_until === null ? null : CarbonImmutable::parse($this->static_code_until);
    }

    /** Chosen, set, and not past its end. */
    public function staticCodeWorks(CarbonImmutable $now): bool
    {
        $until = $this->staticCodeUntil();

        return $this->confirmationDriver() === PhoneVerificationDriver::StaticCode
            && $this->static_code_hash !== null
            && $until instanceof CarbonImmutable
            && $until->greaterThan($now);
    }

    public function staticCodeAllows(PhoneNumber $phone): bool
    {
        return $this->static_code_any_number || in_array($phone->e164(), $this->static_code_numbers, true);
    }

    public function switches(): LaunchSwitches
    {
        return new LaunchSwitches(google: $this->google, apple: $this->apple, confirmation: $this->confirmation);
    }

    /**
     * @return array{google: bool, apple: bool, phone: bool, confirmation: string, static_code_hash: string|null, static_code_length: int|null, static_code_numbers: list<string>, static_code_any_number: bool, static_code_until: string|null}
     */
    public function values(): array
    {
        return [
            'google' => $this->google,
            'apple' => $this->apple,
            'phone' => $this->phone,
            'confirmation' => $this->confirmation,
            'static_code_hash' => $this->static_code_hash,
            'static_code_length' => $this->static_code_length,
            'static_code_numbers' => $this->static_code_numbers,
            'static_code_any_number' => $this->static_code_any_number,
            'static_code_until' => $this->static_code_until,
        ];
    }
}
