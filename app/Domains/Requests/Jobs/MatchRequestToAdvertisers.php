<?php

declare(strict_types=1);

namespace App\Domains\Requests\Jobs;

use App\Domains\Requests\Actions\MatchRequest;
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
 * Finds who can answer a new request and tells them (MatchRequest), off the request that wrote
 * it. It takes the request's id and how far to widen the radii. Running it twice matches and
 * tells nobody twice: `request_matches` has one row per request and account, and each row is
 * told once (invariant 7). One run per request and width waits in the queue at a time.
 */
#[Timeout(120)]
#[Tries(3)]
#[UniqueFor(600)]
final class MatchRequestToAdvertisers implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $requestId, public readonly int $widen = 1) {}

    public function uniqueId(): string
    {
        return "{$this->requestId}:{$this->widen}";
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(MatchRequest $matchRequest): void
    {
        $matchRequest->handle($this->requestId, $this->widen);
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Matching a request failed; the panel can run it again.', ['request_id' => $this->requestId, 'exception' => $exception::class]);
    }
}
