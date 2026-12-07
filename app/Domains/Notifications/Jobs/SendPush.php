<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Jobs;

use App\Domains\Notifications\Actions\SendPushNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pushes one database notification to its account's devices. It takes the notification's id,
 * and the Action behind it sends a given notification once, however often this runs
 * (invariant 7).
 */
#[Timeout(60)]
#[Tries(4)]
final class SendPush implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $notificationId)
    {
        $this->onQueue(Config::string('awez.push.queue'));
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(SendPushNotification $action): void
    {
        $action->handle($this->notificationId);
    }

    public function failed(Throwable $exception): void
    {
        // The notification is in the database either way; only the push is lost.
        Log::warning('A push could not be sent.', ['notification_id' => $this->notificationId, 'exception' => $exception::class]);
    }
}
