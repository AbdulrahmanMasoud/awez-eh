<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Jobs;

use App\Domains\Moderation\Contracts\DeletesDecidedDocuments;
use Illuminate\Contracts\Container\Container;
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
 * Daily: the private images behind decisions made 30 days ago or more go, with their files (a
 * privacy rule, DECISIONS 122 and 130): the national IDs of verification requests and the proof
 * of claims of places. Every domain's own Action tagged DeletesDecidedDocuments runs; one that
 * fails does not stop the others. It takes no id because it acts on whatever is due; running it
 * twice deletes nothing twice (invariant 7).
 */
#[Timeout(600)]
#[Tries(3)]
#[UniqueFor(3600)]
final class DeleteDecidedDocuments implements ShouldBeUnique, ShouldQueue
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

    public function handle(Container $container): void
    {
        $failure = null;

        foreach ($container->tagged(DeletesDecidedDocuments::class) as $action) {
            try {
                if ($action instanceof DeletesDecidedDocuments) {
                    $action->handle();
                }
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Deleting old private documents failed; the next daily run tries again.', ['exception' => $exception::class]);
    }
}
