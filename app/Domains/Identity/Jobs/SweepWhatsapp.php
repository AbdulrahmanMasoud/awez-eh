<?php

declare(strict_types=1);

namespace App\Domains\Identity\Jobs;

use App\Domains\Identity\Actions\SweepWhatsappEvents;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Every ten minutes: queues again the WhatsApp messages nobody read and deletes those kept
 * longer than 30 days.
 */
#[Timeout(120)]
#[Tries(1)]
#[UniqueFor(600)]
final class SweepWhatsapp implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [];
    }

    public function handle(SweepWhatsappEvents $action): void
    {
        $action->handle();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Sweeping WhatsApp messages failed; the next run tries again.', ['exception' => $exception::class]);
    }
}
