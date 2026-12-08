<?php

declare(strict_types=1);

namespace App\Domains\Identity\Jobs;

use App\Domains\Identity\Actions\EndStaticCode as EndStaticCodeAction;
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
 * Every five minutes: ends the static code once its end date passed (step 4.5). Idempotent.
 */
#[Timeout(60)]
#[Tries(1)]
#[UniqueFor(300)]
final class EndStaticCode implements ShouldBeUnique, ShouldQueue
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

    public function handle(EndStaticCodeAction $action): void
    {
        $action->handle();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Ending the static code failed; the next run tries again, and the code already stops working at its end.', ['exception' => $exception::class]);
    }
}
