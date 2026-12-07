<?php

declare(strict_types=1);

namespace App\Domains\Bookings\Jobs;

use App\Domains\Bookings\Actions\DispatchUrgentBooking;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Does what an urgent request needs now: asks the first craftsmen, or, sent again when a round's
 * window ends, the next ones. Run twice, the second finds nothing to do. Not unique: the run
 * delayed to the window's end must not be swallowed by one waiting in the queue.
 */
#[Timeout(60)]
#[Tries(3)]
final class DispatchUrgent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $bookingId)
    {
        $this->afterCommit();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 20];
    }

    public function handle(DispatchUrgentBooking $action): void
    {
        $action->handle($this->bookingId);
    }

    public function failed(Throwable $exception): void
    {
        // The sweep that runs every minute picks the request up.
        Log::warning('Dispatching an urgent request failed.', ['booking_id' => $this->bookingId, 'exception' => $exception::class]);
    }
}
