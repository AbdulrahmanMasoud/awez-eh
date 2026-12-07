<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Jobs;

use App\Domains\Bookings\Actions\FlagViewingsNeedingOutcome;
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
 * Hourly: confirmed viewings a day past their time are marked as waiting for an outcome. It takes no id because it acts on whatever is due; a second run changes nothing (invariant 7).
 */
#[Timeout(300)]
#[Tries(3)]
#[UniqueFor(3600)]
final class FlagOverdueViewings implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(FlagViewingsNeedingOutcome $action): void
    {
        $action->handle();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Marking viewings that wait for an outcome failed; the next hourly run tries again.', ['exception' => $exception::class]);
    }
}
