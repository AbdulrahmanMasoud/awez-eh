<?php

declare(strict_types=1);

namespace App\Support\Deploy;

use Illuminate\Contracts\Config\Repository;

/**
 * What must be true before the app serves real residents (step 4.4). Each problem is one
 * sentence naming the environment variable to change. Production refuses to start while any
 * is left: `awez:check-production` in every container, and the web app at boot.
 */
final readonly class ProductionChecks
{
    private const string LOG_DRIVER = 'log';

    /** The R2 values a disk needs, by disk. */
    private const array R2_DISKS = [
        'r2' => ['key' => 'R2_ACCESS_KEY_ID', 'secret' => 'R2_SECRET_ACCESS_KEY', 'endpoint' => 'R2_ENDPOINT', 'bucket' => 'R2_BUCKET', 'url' => 'R2_PUBLIC_URL'],
        'r2_private' => ['key' => 'R2_ACCESS_KEY_ID', 'secret' => 'R2_SECRET_ACCESS_KEY', 'endpoint' => 'R2_ENDPOINT', 'bucket' => 'R2_PRIVATE_BUCKET'],
    ];

    public function __construct(private Repository $config) {}

    /**
     * @return list<string>
     */
    public function problems(): array
    {
        return array_values(array_filter([
            $this->filled('app.key') ? null : 'APP_KEY is missing: generate one with `php artisan key:generate --show`.',
            $this->config->get('app.debug') === true ? 'APP_DEBUG is on: it shows errors, queries and settings to visitors. Set APP_DEBUG=false.' : null,
            $this->isHttps('app.url') ? null : 'APP_URL is not an https:// address: share links, the sitemap and photos are built on it.',
            $this->config->get('awez.sign_in.fake') === true ? 'AWEZ_SIGN_IN_FAKE is on: anyone could sign in as anyone. Set AWEZ_SIGN_IN_FAKE=false.' : null,
            $this->config->get('awez.phone_verification.driver') === self::LOG_DRIVER ? 'AWEZ_PHONE_VERIFICATION_DRIVER is log: codes would be written to a file and no resident could confirm a number. Set it to whatsapp_inbound.' : null,
            $this->config->get('awez.push.driver') === self::LOG_DRIVER ? 'AWEZ_PUSH_DRIVER is log: no notification would reach a phone. Set it to fcm, with the Firebase service account.' : null,
            $this->lacksFirebaseAccount() ? 'AWEZ_PUSH_DRIVER is fcm, and the Firebase service account is missing: set FIREBASE_CREDENTIALS_BASE64 (or FIREBASE_CREDENTIALS).' : null,
            ...$this->whatsappProblems(),
            $this->hasSignInClient() ? null : 'No sign-in client id is set: nobody could sign in. Set AWEZ_GOOGLE_CLIENT_IDS (and AWEZ_APPLE_CLIENT_IDS when Apple is used).',
            ...$this->mediaDiskProblems(),
        ]));
    }

    private function lacksFirebaseAccount(): bool
    {
        $account = $this->config->get('awez.push.firebase_credentials');

        return $this->config->get('awez.push.driver') === 'fcm' && (in_array($account, [null, '', []], true));
    }

    /**
     * Confirming a number on WhatsApp needs our number (the link residents open), the app's
     * secret (it signs Meta's deliveries) and the webhook's verify token.
     *
     * @return list<string>
     */
    private function whatsappProblems(): array
    {
        if ($this->config->get('awez.phone_verification.driver') !== 'whatsapp_inbound') {
            return [];
        }

        $problems = [];

        foreach (['number' => 'AWEZ_WHATSAPP_NUMBER', 'app_secret' => 'AWEZ_WHATSAPP_APP_SECRET', 'verify_token' => 'AWEZ_WHATSAPP_VERIFY_TOKEN'] as $setting => $environmentName) {
            if (! $this->filled("awez.whatsapp.{$setting}")) {
                $problems[] = "AWEZ_PHONE_VERIFICATION_DRIVER is whatsapp_inbound, and {$environmentName} is missing.";
            }
        }

        return $problems;
    }

    private function hasSignInClient(): bool
    {
        foreach (['google', 'apple'] as $provider) {
            $ids = $this->config->get("awez.sign_in.{$provider}.client_ids");

            if (is_array($ids) && array_filter($ids, fn (mixed $id): bool => is_string($id) && $id !== '') !== []) {
                return true;
            }
        }

        return false;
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
