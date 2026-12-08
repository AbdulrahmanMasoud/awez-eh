<?php

declare(strict_types=1);

namespace App\Support\Deploy;

use Illuminate\Contracts\Config\Repository;

/**
 * The panel's sign-in switches (step 4.5) as the production checks need them: whether Google and
 * Apple sign-in are on, and how a number is confirmed (`whatsapp_inbound` or `static_code`). The
 * checks then ask only for the values a switch that is on needs.
 */
final readonly class LaunchSwitches
{
    public const string WHATSAPP = 'whatsapp_inbound';

    public const string STATIC_CODE = 'static_code';

    /** Where every way in starts on: developers sign in with the fake tokens. */
    private const array DEVELOPMENT_ENVIRONMENTS = ['local', 'testing'];

    public function __construct(
        public bool $google,
        public bool $apple,
        public string $confirmation,
    ) {}

    /**
     * What the switches start as, from the environment, so a first deploy passes its own checks
     * and nobody is locked out: a provider is on when its client ids are set (or the fake sign-in
     * is, or developers are at work), and numbers are confirmed on WhatsApp when it is set up, or
     * with the static code otherwise, which stays unusable until the owner sets a code.
     */
    public static function firstValues(Repository $config, string $environment): self
    {
        $developing = in_array($environment, self::DEVELOPMENT_ENVIRONMENTS, true) || $config->get('awez.sign_in.fake') === true;

        return new self(
            google: $developing || self::hasClientIds($config, 'google'),
            apple: $developing || self::hasClientIds($config, 'apple'),
            confirmation: self::whatsappIsSetUp($config) ? self::WHATSAPP : self::STATIC_CODE,
        );
    }

    public static function hasClientIds(Repository $config, string $provider): bool
    {
        $ids = $config->get("awez.sign_in.{$provider}.client_ids");

        return is_array($ids) && array_filter($ids, fn (mixed $id): bool => is_string($id) && $id !== '') !== [];
    }

    /**
     * @return array<string, string> The WhatsApp values confirmation needs and lacks, by environment name.
     */
    public static function missingWhatsappValues(Repository $config): array
    {
        $missing = [];

        foreach (['number' => 'AWEZ_WHATSAPP_NUMBER', 'app_secret' => 'AWEZ_WHATSAPP_APP_SECRET', 'verify_token' => 'AWEZ_WHATSAPP_VERIFY_TOKEN'] as $setting => $environmentName) {
            $value = $config->get("awez.whatsapp.{$setting}");

            if (! is_string($value) || $value === '') {
                $missing[$setting] = $environmentName;
            }
        }

        return $missing;
    }

    public static function whatsappIsSetUp(Repository $config): bool
    {
        return self::missingWhatsappValues($config) === [];
    }
}
