<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Jobs;

use App\Domains\Bookings\Actions\SweepUrgentBookings;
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
 * The safety net of the urgent rounds (step 3.3): once a minute, whatever the timed jobs missed.
 */
#[Timeout(55)]
#[Tries(1)]
#[UniqueFor(60)]
final class SweepUrgent implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function handle(SweepUrgentBookings $action): void
    {
        $action->handle();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Sweeping urgent requests failed; the next minute tries again.', ['exception' => $exception::class]);
    }
}
