<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Jobs;

use App\Domains\Bookings\Actions\DeclineUnansweredBookings;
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
 * Every 15 minutes: bookings nobody answered in time are declined by the system. It takes no id because it acts on whatever is due; a second run finds them declined already and tells nobody again (invariant 7).
 */
#[Timeout(300)]
#[Tries(3)]
#[UniqueFor(900)]
final class DeclineStaleBookings implements ShouldBeUnique, ShouldQueue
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

    public function handle(DeclineUnansweredBookings $action): void
    {
        $action->handle();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Declining unanswered bookings failed; the next run tries again.', ['exception' => $exception::class]);
    }
}
