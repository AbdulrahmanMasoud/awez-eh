<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Exceptions\InvalidSignInSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Settings\SignInSettings;
use App\Exceptions\InvalidPhoneNumber;
use App\Support\Deploy\LaunchSwitches;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;

/**
 * Saves إعدادات الدخول (step 4.5), refusing what would lock people out or could not work: every
 * way in off, Google or Apple on without their client ids, WhatsApp before it is set up, and a
 * static code without a code, without numbers (or "any number"), or without an end within 30
 * days. A new code is kept only as a hash; leaving it empty keeps the old one. The log never holds
 * the code nor whole numbers.
 */
final readonly class UpdateSignInSettings
{
    public const int MAX_STATIC_CODE_DAYS = 30;

    public const int MIN_STATIC_CODE_LENGTH = 6;

    public const int MAX_STATIC_CODE_LENGTH = 12;

    public function __construct(
        private SignInSettings $settings,
        private SaveSettings $saveSettings,
        private Config $config,
    ) {}

    /**
     * @param  list<string>  $numbers  As typed: any common way of writing an Egyptian mobile.
     *
     * @throws InvalidSignInSettings
     */
    public function handle(User $admin, bool $google, bool $apple, bool $phone, string $confirmation, #[\SensitiveParameter] ?string $staticCode, array $numbers, bool $anyNumber, ?CarbonImmutable $until): SignInSettings
    {
        $errors = [];
        $now = CarbonImmutable::instance(Date::now());

        if (! $google && ! $apple && ! $phone) {
            $errors['google'] = __('admin.sign_in_settings.errors.one_method');
        }

        foreach (['google' => $google, 'apple' => $apple] as $provider => $on) {
            if ($on && ! LaunchSwitches::hasClientIds($this->config, $provider)) {
                $errors[$provider] = __('admin.sign_in_settings.errors.client_ids', ['name' => strtoupper("AWEZ_{$provider}_CLIENT_IDS")]);
            }
        }

        $driver = PhoneVerificationDriver::tryFrom($confirmation);

        if ($driver === PhoneVerificationDriver::WhatsappInbound && ! LaunchSwitches::whatsappIsSetUp($this->config)) {
            $errors['confirmation'] = __('admin.sign_in_settings.errors.whatsapp', ['names' => implode(', ', LaunchSwitches::missingWhatsappValues($this->config))]);
        } elseif ($driver !== PhoneVerificationDriver::WhatsappInbound && $driver !== PhoneVerificationDriver::StaticCode) {
            $errors['confirmation'] = __('admin.sign_in_settings.errors.confirmation');
        }

        $staticCode = $staticCode === null || trim($staticCode) === '' ? null : trim($staticCode);
        $phones = [];

        if ($driver === PhoneVerificationDriver::StaticCode) {
            $errors += $this->staticCodeErrors($staticCode, $numbers, $anyNumber, $until, $now, $phones);
        }

        if ($errors !== []) {
            throw new InvalidSignInSettings(array_map(strval(...), $errors));
        }

        $values = [
            'google' => $google,
            'apple' => $apple,
            'phone' => $phone,
            'confirmation' => $confirmation,
        ];

        if ($driver === PhoneVerificationDriver::StaticCode) {
            $values += [
                'static_code_numbers' => $phones,
                'static_code_any_number' => $anyNumber,
                'static_code_until' => $until?->utc()->toIso8601ZuluString(),
            ];

            if ($staticCode !== null) {
                $values['static_code_hash'] = Hash::make($staticCode);
                $values['static_code_length'] = strlen($staticCode);
            }
        }

        $this->saveSettings->handle($this->settings, $admin, $this->settings->values(), $values, $this->forLog(...));

        return $this->settings;
    }

    /**
     * @param  list<string>  $numbers
     * @param  list<string>  $phones  Filled with the numbers in E.164, in order, once each.
     * @return array<string, string>
     */
    private function staticCodeErrors(?string $staticCode, array $numbers, bool $anyNumber, ?CarbonImmutable $until, CarbonImmutable $now, array &$phones): array
    {
        $errors = [];

        if ($staticCode === null && $this->settings->static_code_hash === null) {
            $errors['static_code'] = __('admin.sign_in_settings.errors.code_required');
        } elseif ($staticCode !== null && preg_match('/\A\d{'.self::MIN_STATIC_CODE_LENGTH.','.self::MAX_STATIC_CODE_LENGTH.'}\z/', $staticCode) !== 1) {
            $errors['static_code'] = __('admin.sign_in_settings.errors.code_digits', ['min' => self::MIN_STATIC_CODE_LENGTH, 'max' => self::MAX_STATIC_CODE_LENGTH]);
        }

        foreach ($numbers as $number) {
            try {
                $phones[] = PhoneNumber::from($number)->e164();
            } catch (InvalidPhoneNumber) {
                $errors['static_code_numbers'] = __('admin.sign_in_settings.errors.number', ['number' => $number]);
            }
        }

        $phones = array_values(array_unique($phones));

        if ($phones === [] && ! $anyNumber) {
            $errors['static_code_numbers'] ??= __('admin.sign_in_settings.errors.numbers_required');
        }

        if (! $until instanceof CarbonImmutable || $until->lessThanOrEqualTo($now) || $until->greaterThan($now->addDays(self::MAX_STATIC_CODE_DAYS))) {
            $errors['static_code_until'] = __('admin.sign_in_settings.errors.until', ['days' => self::MAX_STATIC_CODE_DAYS]);
        }

        return $errors;
    }

    /**
     * What the admin log keeps: whether the code changed, never it nor its hash, and the numbers
     * masked.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function forLog(array $values): array
    {
        if (array_key_exists('static_code_hash', $values)) {
            $values['static_code'] = $values['static_code_hash'] === null ? 'none' : 'set';
        }

        if (is_array($values['static_code_numbers'] ?? null)) {
            $values['static_code_numbers'] = array_map(
                fn (mixed $number): string => is_string($number) ? PhoneNumber::from($number)->mask() : '',
                $values['static_code_numbers'],
            );
        }

        unset($values['static_code_hash'], $values['static_code_length']);

        return $values;
    }
}
