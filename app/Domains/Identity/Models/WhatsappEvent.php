<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models;

use App\Domains\Identity\Enums\WhatsappOutcome;
use Carbon\CarbonImmutable;
use Database\Factories\WhatsappEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A message our WhatsApp number received, stored once by its WhatsApp id before anything reads
 * it (step 4.3b). It belongs to nobody: the sender is only a number until a code matches. Rows
 * are deleted after 30 days.
 *
 * @property string $message_id
 * @property string $sender
 * @property array<string, mixed> $payload
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 * @property WhatsappOutcome|null $outcome
 * @property CarbonImmutable|null $replied_at
 */
#[Fillable(['message_id', 'sender', 'payload', 'received_at'])]
#[UseFactory(WhatsappEventFactory::class)]
final class WhatsappEvent extends Model
{
    /** @use HasFactory<WhatsappEventFactory> */
    use HasFactory;

    use HasUuids;

    /** What the sender wrote, when the message is text. */
    public function text(): ?string
    {
        $body = data_get($this->payload, 'text.body');

        return data_get($this->payload, 'type') === 'text' && is_string($body) ? $body : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'outcome' => WhatsappOutcome::class,
            'replied_at' => 'immutable_datetime',
        ];
    }
}
