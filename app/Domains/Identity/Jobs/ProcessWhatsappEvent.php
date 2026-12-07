<?php

declare(strict_types=1);

namespace App\Domains\Identity\Jobs;

use App\Domains\Identity\Actions\HandleWhatsappEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads one stored WhatsApp message and answers it. It takes the row's id; the Action behind it
 * confirms a number once and replies once however often this runs (invariant 7).
 */
#[Timeout(60)]
#[Tries(4)]
final class ProcessWhatsappEvent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $eventId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(HandleWhatsappEvent $action): void
    {
        $action->handle($this->eventId);
    }

    public function failed(Throwable $exception): void
    {
        // The id only: neither the sender's number nor what they wrote.
        Log::warning('A WhatsApp message could not be handled.', ['event_id' => $this->eventId, 'exception' => $exception::class]);
    }
}
