<?php

declare(strict_types=1);

namespace App\Http\Requests\Webhooks;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;

/**
 * Meta's check that the webhook's address is ours: it sends the verify token we gave it and
 * expects its challenge back. PHP reads `hub.mode` as `hub_mode`.
 */
final class VerifyWhatsappWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        $expected = Config::get('awez.whatsapp.verify_token');
        $given = $this->query('hub_verify_token');

        // With no token configured nothing matches: an empty string never opens the door.
        return $this->query('hub_mode') === 'subscribe'
            && is_string($expected) && $expected !== ''
            && is_string($given)
            && hash_equals($expected, $given);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'hub_challenge' => ['required', 'string', 'max:255'],
        ];
    }

    public function challenge(): string
    {
        return $this->string('hub_challenge')->toString();
    }
}
