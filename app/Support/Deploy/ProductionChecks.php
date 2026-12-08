<?php

declare(strict_types=1);

namespace App\Support\Deploy;

use Illuminate\Contracts\Config\Repository;

/**
 * What must be true before the app serves real residents (step 4.4). Each problem is one
 * sentence naming the environment variable to change. Production refuses to start while any
 * is left: `awez:check-production` in every container, and the web app at boot.
 *
 * Given the panel's sign-in switches (step 4.5), it asks only for what a switch that is on needs:
 * Google's or Apple's client ids while that sign-in is on, WhatsApp's values while numbers are
 * confirmed there. The web app's boot check gives none and reads the environment only: the
 * switches are checked when a container starts and when they are saved.
 */
final readonly class ProductionChecks
{
    private const string LOG_DRIVER = 'log';

    /** The push drivers production may run: Firebase, or none until it exists. */
    private const array PUSH_DRIVERS = ['fcm', 'none'];

    /** The R2 values a disk needs, by disk. */
    private const array R2_DISKS = [
        'r2' => ['key' => 'R2_ACCESS_KEY_ID', 'secret' => 'R2_SECRET_ACCESS_KEY', 'endpoint' => 'R2_ENDPOINT', 'bucket' => 'R2_BUCKET', 'url' => 'R2_PUBLIC_URL'],
        'r2_private' => ['key' => 'R2_ACCESS_KEY_ID', 'secret' => 'R2_SECRET_ACCESS_KEY', 'endpoint' => 'R2_ENDPOINT', 'bucket' => 'R2_PRIVATE_BUCKET'],
    ];

    public function __construct(private Repository $config) {}

    /**
     * @return list<string>
     */
    public function problems(?LaunchSwitches $switches = null): array
    {
        return array_values(array_filter([
            $this->filled('app.key') ? null : 'APP_KEY is missing: generate one with `php artisan key:generate --show`.',
            $this->config->get('app.debug') === true ? 'APP_DEBUG is on: it shows errors, queries and settings to visitors. Set APP_DEBUG=false.' : null,
            $this->isHttps('app.url') ? null : 'APP_URL is not an https:// address: share links, the sitemap and photos are built on it.',
            $this->config->get('awez.sign_in.fake') === true ? 'AWEZ_SIGN_IN_FAKE is on: anyone could sign in as anyone. Set AWEZ_SIGN_IN_FAKE=false.' : null,
            $this->config->get('awez.phone_verification.driver') === self::LOG_DRIVER ? 'AWEZ_PHONE_VERIFICATION_DRIVER is log: codes would be written to a file and no resident could confirm a number. Remove it: the panel\'s sign-in settings choose.' : null,
            $this->pushDriverProblem(),
            $this->lacksFirebaseAccount() ? 'AWEZ_PUSH_DRIVER is fcm, and the Firebase service account is missing: set FIREBASE_CREDENTIALS_BASE64 (or FIREBASE_CREDENTIALS), or set AWEZ_PUSH_DRIVER=none until Firebase exists.' : null,
            ...($switches instanceof LaunchSwitches ? $this->switchProblems($switches) : []),
            ...$this->mediaDiskProblems(),
        ]));
    }

    private function lacksFirebaseAccount(): bool
    {
        $account = $this->config->get('awez.push.firebase_credentials');

        return $this->config->get('awez.push.driver') === 'fcm' && (in_array($account, [null, '', []], true));
    }

    private function pushDriverProblem(): ?string
    {
        $driver = $this->config->get('awez.push.driver');

        return match (true) {
            $driver === self::LOG_DRIVER => 'AWEZ_PUSH_DRIVER is log: no notification would reach a phone. Set it to fcm, with the Firebase service account, or to none until Firebase exists.',
            ! in_array($driver, self::PUSH_DRIVERS, true) => 'AWEZ_PUSH_DRIVER is none of '.implode(', ', self::PUSH_DRIVERS).'.',
            default => null,
        };
    }

    /**
     * What the switches that are on need: each provider's client ids, and on WhatsApp our number
     * (the link residents open), the app's secret (it signs Meta's deliveries) and the webhook's
     * verify token.
     *
     * @return list<string>
     */
    private function switchProblems(LaunchSwitches $switches): array
    {
        $problems = [];

        if ($switches->google && ! LaunchSwitches::hasClientIds($this->config, 'google')) {
            $problems[] = 'Google sign-in is on, and AWEZ_GOOGLE_CLIENT_IDS is missing: set it, or turn Google off in the panel\'s sign-in settings.';
        }

        if ($switches->apple && ! LaunchSwitches::hasClientIds($this->config, 'apple')) {
            $problems[] = 'Apple sign-in is on, and AWEZ_APPLE_CLIENT_IDS is missing: set it, or turn Apple off in the panel\'s sign-in settings.';
        }

        if ($switches->confirmation === LaunchSwitches::WHATSAPP) {
            foreach (LaunchSwitches::missingWhatsappValues($this->config) as $environmentName) {
                $problems[] = "Confirmation is on WhatsApp, and {$environmentName} is missing: set it, or choose the static code in the panel's sign-in settings.";
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function mediaDiskProblems(): array
    {
        $problems = [];

        foreach (['MEDIA_DISK' => 'awez.media.disk', 'MEDIA_PRIVATE_DISK' => 'awez.media.private_disk'] as $name => $key) {
            $disk = $this->config->get($key);

            if (! is_string($disk)) {
                continue;
            }

            foreach (self::R2_DISKS[$disk] ?? [] as $setting => $environmentName) {
                if (! $this->filled("filesystems.disks.{$disk}.{$setting}")) {
                    $problems[] = "{$name} is {$disk}, and {$environmentName} is missing.";
                }
            }
        }

        return array_values(array_unique($problems));
    }

    private function isHttps(string $key): bool
    {
        $value = $this->config->get($key);

        return is_string($value) && str_starts_with($value, 'https://');
    }

    private function filled(string $key): bool
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '';
    }
}
