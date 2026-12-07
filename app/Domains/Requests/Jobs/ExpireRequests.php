<?php

declare(strict_types=1);

namespace App\Domains\Requests\Jobs;

use App\Domains\Requests\Actions\ExpireDueRequests;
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
 * Hourly: open requests past their `expires_at` become expired. It takes no id because it acts
 * on whatever is due; running it twice changes nothing more and tells nobody anything
 * (invariant 7). A request past its expiry is already hidden before this runs
 * (ServiceRequest::isOpen): the job only makes the status say so.
 */
#[Timeout(300)]
#[Tries(3)]
#[UniqueFor(3600)]
final class ExpireRequests implements ShouldBeUnique, ShouldQueue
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

    public function handle(ExpireDueRequests $expireDueRequests): void
    {
        $expireDueRequests->handle();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Expiring old requests failed; the next hourly run tries again.', ['exception' => $exception::class]);
    }
}
