<?php

declare(strict_types=1);

namespace App\Domains\Services\Jobs;

use App\Domains\Services\Actions\EndStaleAvailability;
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
 * Turns off the availability of craftsmen who did not renew it (step 4.2).
 */
#[Timeout(300)]
#[Tries(3)]
#[UniqueFor(600)]
final class EndStaleAvailabilities implements ShouldBeUnique, ShouldQueue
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

    public function handle(EndStaleAvailability $action): void
    {
        $action->handle();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Ending stale availability failed; the next run tries again.', ['exception' => $exception::class]);
    }
}
