<?php

declare(strict_types=1);

namespace App\Domains\Services\Jobs;

use App\Domains\Services\Actions\DeleteVerificationDocuments;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Daily: the ID images of verification requests decided 30 days ago or more go, with their files
 * (a privacy rule, DECISIONS 122). It takes no id because it acts on whatever is due; running it
 * twice deletes nothing twice (invariant 7).
 */
#[Timeout(600)]
#[Tries(3)]
#[UniqueFor(3600)]
final class DeleteDecidedVerificationDocuments implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct()
    {
        $this->onQueue(Config::string('awez.media.queue'));
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(DeleteVerificationDocuments $deleteVerificationDocuments): void
    {
        $deleteVerificationDocuments->handle();
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Deleting old verification documents failed; the next daily run tries again.', ['exception' => $exception::class]);
    }
}
