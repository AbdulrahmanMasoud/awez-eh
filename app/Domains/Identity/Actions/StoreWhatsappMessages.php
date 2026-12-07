<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Jobs\ProcessWhatsappEvent;
use App\Domains\Identity\Models\WhatsappEvent;
use Illuminate\Support\Facades\Date;

/**
 * What the webhook does with the messages of one delivery: each is stored once by its WhatsApp
 * id and handed to a job. Meta delivers again when we answer late, so a message seen before is
 * left alone. Nothing is read here beyond the id and the sender.
 */
final readonly class StoreWhatsappMessages
{
    /**
     * @param  list<array{id: string, from: string}&array<string, mixed>>  $messages
     * @return int How many were new.
     */
    public function handle(array $messages): int
    {
        $stored = 0;

        foreach ($messages as $message) {
            $event = WhatsappEvent::query()->firstOrCreate(
                ['message_id' => $message['id']],
                ['sender' => $message['from'], 'payload' => $message, 'received_at' => Date::now()],
            );

            if ($event->wasRecentlyCreated) {
                ProcessWhatsappEvent::dispatch($event->id);
                $stored++;
            }
        }

        return $stored;
    }
}
