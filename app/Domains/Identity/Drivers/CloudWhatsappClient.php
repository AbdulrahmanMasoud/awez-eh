<?php

declare(strict_types=1);

namespace App\Domains\Identity\Drivers;

use App\Domains\Identity\Contracts\WhatsappClient;
use App\Support\PhoneNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;

/**
 * Meta's WhatsApp Cloud API: one text message from our number to a resident who wrote to us.
 */
final readonly class CloudWhatsappClient implements WhatsappClient
{
    private const int TIMEOUT_SECONDS = 10;

    public function __construct(
        private HttpFactory $http,
        private string $graphUrl,
        private string $phoneNumberId,
        #[\SensitiveParameter] private string $accessToken,
    ) {}

    public function sendText(PhoneNumber $to, string $body): void
    {
        try {
            $response = $this->http
                ->withToken($this->accessToken)
                ->timeout(self::TIMEOUT_SECONDS)
                ->acceptJson()
                ->post("{$this->graphUrl}/{$this->phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    // WhatsApp ids are the number's digits, without the plus.
                    'to' => ltrim($to->e164(), '+'),
                    'type' => 'text',
                    'text' => ['preview_url' => false, 'body' => $body],
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('WhatsApp could not be reached.', $exception->getCode(), previous: $exception);
        }

        if ($response->failed()) {
            // The status only: the body may repeat the number.
            throw new RuntimeException("WhatsApp refused the message with status {$response->status()}.");
        }
    }
}
