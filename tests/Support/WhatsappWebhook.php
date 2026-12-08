<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domains\Identity\Contracts\WhatsappClient;
use App\Domains\Identity\Settings\SignInSettings;
use App\Support\PhoneNumber;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Meta's side of the WhatsApp webhook in tests: payloads from the fixtures, signed with the app
 * secret the test configured. As a WhatsappClient it keeps the replies instead of sending them.
 */
final class WhatsappWebhook implements WhatsappClient
{
    public const string APP_SECRET = 'app-secret-of-the-tests';

    public const string VERIFY_TOKEN = 'verify-token-of-the-tests';

    public const string OUR_NUMBER = '201000000000';

    public const string PATH = '/webhooks/whatsapp';

    /** @var list<array{to: string, body: string}> */
    public array $sent = [];

    /** How many of the next sends fail, as when WhatsApp cannot be reached. */
    public int $failures = 0;

    /** The settings a deployment gives, for the driver and the webhook; the panel chooses WhatsApp. */
    public static function configure(): void
    {
        SignInSettings::fake(['confirmation' => 'whatsapp_inbound']);
        config([
            'awez.phone_verification.driver' => 'settings',
            'awez.whatsapp.number' => self::OUR_NUMBER,
            'awez.whatsapp.app_secret' => self::APP_SECRET,
            'awez.whatsapp.verify_token' => self::VERIFY_TOKEN,
        ]);
    }

    /** A delivery of one message, as raw JSON. */
    public static function payload(string $sender, string $text, ?string $messageId = null, string $fixture = 'text-message'): string
    {
        return strtr((string) file_get_contents(dirname(__DIR__)."/Fixtures/whatsapp/{$fixture}.json"), [
            '__SENDER__' => $sender,
            '__MESSAGE_ID__' => $messageId ?? 'wamid.'.Str::random(32),
            '__TEXT__' => $text,
        ]);
    }

    public static function signature(string $body, string $secret = self::APP_SECRET): string
    {
        return 'sha256='.hash_hmac('sha256', $body, $secret);
    }

    /**
     * Posts a delivery with the given signature, or a valid one.
     *
     * @return TestResponse<Response>
     */
    public static function deliver(string $body, ?string $signature = null): TestResponse
    {
        return test()->call('POST', self::PATH, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature ?? self::signature($body),
        ], content: $body);
    }

    /** The code inside a wa.me link the API answered with. */
    public static function codeIn(string $link): string
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        preg_match('/\d{6}/', is_string($query['text'] ?? null) ? $query['text'] : '', $matches);

        return $matches[0] ?? '';
    }

    public function sendText(PhoneNumber $to, string $body): void
    {
        if ($this->failures > 0) {
            $this->failures--;

            throw new RuntimeException('WhatsApp could not be reached.');
        }

        $this->sent[] = ['to' => $to->e164(), 'body' => $body];
    }
}
