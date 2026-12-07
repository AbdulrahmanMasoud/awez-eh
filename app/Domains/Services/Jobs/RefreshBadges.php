<?php

declare(strict_types=1);

namespace App\Domains\Services\Jobs;

use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Services\Actions\RefreshProviderBadges;
use App\Domains\Services\Models\Provider;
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
 * Daily: every craftsman's earned badges are worked out again, since their thresholds are
 * settings and "the latest bookings" moves on. It takes no id because it acts on everyone; a
 * second run writes nothing (invariant 7).
 */
#[Timeout(900)]
#[Tries(3)]
#[UniqueFor(3600)]
final class RefreshBadges implements ShouldBeUnique, ShouldQueue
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

    public function handle(RefreshProviderBadges $action): void
    {
        Provider::query()
            ->where('status', '!=', ContentStatus::Archived)
            ->select(['id'])
            ->lazyById()
            ->each(fn (Provider $provider): array => $action->handle($provider));
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Refreshing the craftsmen\'s badges failed; tomorrow\'s run tries again.', ['exception' => $exception::class]);
    }
}
