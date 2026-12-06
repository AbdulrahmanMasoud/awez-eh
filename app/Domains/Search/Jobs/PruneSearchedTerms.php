<?php

declare(strict_types=1);

namespace App\Domains\Search\Jobs;

use App\Domains\Search\Models\SearchedTerm;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Daily: what people searched for is kept for 180 days (`awez.search.terms.keep_days`), then
 * deleted. It takes no id because it acts on whatever is due; running it twice deletes nothing
 * twice (invariant 7).
 */
#[Timeout(120)]
#[Tries(3)]
#[UniqueFor(3600)]
final class PruneSearchedTerms implements ShouldBeUnique, ShouldQueue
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

    public function handle(): void
    {
        SearchedTerm::query()
            ->where('searched_on', '<', Date::now()->subDays(Config::integer('awez.search.terms.keep_days'))->toDateString())
            ->delete();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Deleting old search terms failed; the next daily run tries again.', ['exception' => $exception::class]);
    }
}
