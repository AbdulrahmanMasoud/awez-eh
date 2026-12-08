<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Identity\Contracts\PhoneVerifier;
use App\Domains\Identity\Contracts\WhatsappClient;
use App\Domains\Identity\Drivers\AppleIdentityTokenVerifier;
use App\Domains\Identity\Drivers\CloudWhatsappClient;
use App\Domains\Identity\Drivers\GoogleIdentityTokenVerifier;
use App\Domains\Identity\Drivers\IdentityTokenVerifiers;
use App\Domains\Identity\Drivers\IdTokenDecoder;
use App\Domains\Identity\Drivers\JsonWebKeys;
use App\Domains\Identity\Drivers\LogPhoneVerifier;
use App\Domains\Identity\Drivers\LogWhatsappClient;
use App\Domains\Identity\Drivers\PhoneCodeIssuer;
use App\Domains\Identity\Drivers\StaticCodePhoneVerifier;
use App\Domains\Identity\Drivers\WhatsappPhoneVerifier;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Enums\WhatsappClientDriver;
use App\Domains\Identity\Policies\RolePolicy;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Identity\Support\PhoneCodeHasher;
use App\Domains\Identity\Support\WhatsappCode;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Spatie\Permission\Models\Role;

/**
 * Sign-in and phone confirmation (ADR 0003): the drivers, built from config/awez.php, and the
 * refusal to run a development-only driver anywhere but local and testing. The app serving
 * requests refuses at boot; anything else (a queue worker, a command) refuses when it resolves
 * a driver. Console commands that never touch one, such as Composer's package:discover during
 * an install that has no .env yet, still run.
 */
final class IdentityServiceProvider extends ServiceProvider
{
    /** Where the fake sign-in and the `log` phone driver may run. */
    public const array DEVELOPMENT_ENVIRONMENTS = ['local', 'testing'];

    public function register(): void
    {
        $this->app->singleton(PhoneCodeHasher::class, fn (): PhoneCodeHasher => new PhoneCodeHasher(Config::string('app.key')));

        $this->app->bind(JsonWebKeys::class, fn (Application $app): JsonWebKeys => new JsonWebKeys(
            $app->make(HttpFactory::class),
            $app->make('cache.store'),
            Config::integer('awez.sign_in.keys_cache_seconds'),
        ));

        $this->app->bind(IdTokenDecoder::class, fn (Application $app): IdTokenDecoder => new IdTokenDecoder(
            $app->make(JsonWebKeys::class),
            Config::integer('awez.sign_in.leeway_seconds'),
        ));

        foreach (['google' => GoogleIdentityTokenVerifier::class, 'apple' => AppleIdentityTokenVerifier::class] as $provider => $verifier) {
            $this->app->bind($verifier, fn (Application $app): GoogleIdentityTokenVerifier|AppleIdentityTokenVerifier => new $verifier(
                $app->make(IdTokenDecoder::class),
                Config::string("awez.sign_in.{$provider}.keys_url"),
                $this->strings("awez.sign_in.{$provider}.client_ids"),
                $this->strings("awez.sign_in.{$provider}.issuers"),
            ));
        }

        $this->app->bind(function (Application $app): IdentityTokenVerifiers {
            $this->refuseDevelopmentDrivers();

            return new IdentityTokenVerifiers($app, Config::boolean('awez.sign_in.fake'));
        });

        $this->app->bind(PhoneCodeIssuer::class, fn (Application $app): PhoneCodeIssuer => new PhoneCodeIssuer(
            $app->make(PhoneCodeHasher::class),
            Config::integer('awez.phone_verification.code_length'),
            Config::integer('awez.phone_verification.expires_minutes'),
        ));

        // `log` is the development override (AWEZ_PHONE_VERIFICATION_DRIVER); anywhere else the
        // panel's sign-in settings choose, read each time a driver is resolved (step 4.5).
        $this->app->bind(function (Application $app): PhoneVerifier {
            $this->refuseDevelopmentDrivers();

            if (Config::string('awez.phone_verification.driver') === PhoneVerificationDriver::Log->value) {
                return new LogPhoneVerifier(
                    $app->make(PhoneCodeIssuer::class),
                    $app->make(LogManager::class)->channel('phone_verification'),
                );
            }

            $settings = $app->make(SignInSettings::class);

            return match ($settings->confirmationDriver()) {
                PhoneVerificationDriver::WhatsappInbound => new WhatsappPhoneVerifier(
                    $app->make(PhoneCodeIssuer::class),
                    $this->whatsappSetting('number', 'AWEZ_WHATSAPP_NUMBER'),
                ),
                PhoneVerificationDriver::StaticCode, PhoneVerificationDriver::Log => new StaticCodePhoneVerifier(
                    $app->make(PhoneCodeIssuer::class),
                    $settings,
                ),
            };
        });
        $this->app->bind(WhatsappCode::class, fn (): WhatsappCode => new WhatsappCode(Config::integer('awez.phone_verification.code_length')));

        $this->app->bind(fn (Application $app): WhatsappClient => match (WhatsappClientDriver::from(Config::string('awez.whatsapp.client'))) {
            WhatsappClientDriver::Log => new LogWhatsappClient($app->make(LogManager::class)->channel('whatsapp')),
            WhatsappClientDriver::Cloud => new CloudWhatsappClient(
                $app->make(HttpFactory::class),
                rtrim(Config::string('awez.whatsapp.graph_url'), '/'),
                $this->whatsappSetting('phone_number_id', 'AWEZ_WHATSAPP_PHONE_NUMBER_ID'),
                $this->whatsappSetting('access_token', 'AWEZ_WHATSAPP_ACCESS_TOKEN'),
            ),
        });
    }

    public function boot(): void
    {
        // Spatie's Role is not ours, so its policy is registered by hand (Shield's roles screen).
        Gate::policy(Role::class, RolePolicy::class);

        if (! $this->app->runningInConsole()) {
            $this->refuseDevelopmentDrivers();
        }
    }

    /**
     * A fake sign-in or codes written to a log would let anyone in: they never run where real
     * residents are.
     */
    public function refuseDevelopmentDrivers(): void
    {
        if ($this->app->environment(self::DEVELOPMENT_ENVIRONMENTS)) {
            return;
        }

        if (Config::boolean('awez.sign_in.fake')) {
            throw new LogicException('AWEZ_SIGN_IN_FAKE is for local and testing only.');
        }

        if (Config::string('awez.phone_verification.driver') === PhoneVerificationDriver::Log->value) {
            throw new LogicException('The log phone verification driver is for local and testing only; set AWEZ_PHONE_VERIFICATION_DRIVER.');
        }
    }

    /**
     * Confirmation on WhatsApp cannot work half set up: without our number there is no link. The
     * panel refuses to choose it before then, and the production checks name what is missing.
     */
    private function whatsappSetting(string $key, string $environmentName): string
    {
        $value = Config::get("awez.whatsapp.{$key}");

        if (! is_string($value) || $value === '') {
            throw new LogicException("WhatsApp is not set up: {$environmentName} is missing.");
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function strings(string $key): array
    {
        return array_values(array_filter(Config::array($key), is_string(...)));
    }
}
