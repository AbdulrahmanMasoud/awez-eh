<?php

declare(strict_types=1);

namespace App\Http\Requests\Webhooks;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;

/**
 * A delivery from Meta. It is ours to read only when `X-Hub-Signature-256` is the HMAC of the
 * raw body under our app secret, compared in constant time; anything else is refused before a
 * byte is stored.
 */
final class ReceiveWhatsappWebhookRequest extends FormRequest
{
    private const string SIGNATURE_PREFIX = 'sha256=';

    public function authorize(): bool
    {
        $secret = Config::get('awez.whatsapp.app_secret');
        $signature = $this->header('X-Hub-Signature-256');

        if (! is_string($secret) || $secret === '' || ! is_string($signature) || ! str_starts_with($signature, self::SIGNATURE_PREFIX)) {
            return false;
        }

        return hash_equals(self::SIGNATURE_PREFIX.hash_hmac('sha256', $this->getContent(), $secret), $signature);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        // Meta's payload is stored as it came; a delivery with no message in it is fine.
        return [];
    }

    /**
     * The messages of this delivery, each as Meta sent it. Statuses of our own messages and
     * anything without an id and a sender are left out.
     *
     * @return list<array{id: string, from: string}&array<string, mixed>>
     */
    public function received(): array
    {
        $messages = [];

        foreach ((array) $this->json('entry', []) as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                foreach ((array) data_get($change, 'value.messages', []) as $message) {
                    if (is_array($message) && is_string($message['id'] ?? null) && is_string($message['from'] ?? null) && $message['id'] !== '' && ctype_digit($message['from'])) {
                        /** @var array{id: string, from: string}&array<string, mixed> $message */
                        $messages[] = $message;
                    }
                }
            }
        }

        return $messages;
    }
}
