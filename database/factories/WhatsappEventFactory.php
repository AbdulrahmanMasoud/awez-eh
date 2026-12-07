<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Enums\WhatsappOutcome;
use App\Domains\Identity\Models\WhatsappEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * A text message just received and not read yet.
 *
 * @extends Factory<WhatsappEvent>
 */
final class WhatsappEventFactory extends Factory
{
    #[\Override]
    protected $model = WhatsappEvent::class;

    public function definition(): array
    {
        $sender = '2010'.fake()->numerify('########');
        $messageId = 'wamid.'.Str::random(40);

        return [
            'message_id' => $messageId,
            'sender' => $sender,
            'payload' => self::text($messageId, $sender, 'السلام عليكم'),
            'received_at' => Date::now(),
        ];
    }

    /**
     * A text message as Meta sends it.
     *
     * @return array<string, mixed>
     */
    public static function text(string $messageId, string $sender, string $body): array
    {
        return ['from' => $sender, 'id' => $messageId, 'timestamp' => (string) Date::now()->getTimestamp(), 'type' => 'text', 'text' => ['body' => $body]];
    }

    /** From this WhatsApp number, saying this. */
    public function saying(string $text, ?string $sender = null): static
    {
        return $this->state(function (array $attributes) use ($text, $sender): array {
            $from = $sender ?? (is_string($attributes['sender'] ?? null) ? $attributes['sender'] : '');
            $messageId = is_string($attributes['message_id'] ?? null) ? $attributes['message_id'] : '';

            return ['sender' => $from, 'payload' => self::text($messageId, $from, $text)];
        });
    }

    /** Read already, with this outcome, and answered unless told otherwise. */
    public function processed(WhatsappOutcome $outcome, bool $replied = true): static
    {
        return $this->state(fn (): array => [])->afterCreating(function (WhatsappEvent $event) use ($outcome, $replied): void {
            $event->forceFill(['processed_at' => $event->received_at, 'outcome' => $outcome, 'replied_at' => $replied ? $event->received_at : null])->save();
        });
    }
}
