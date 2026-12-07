<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Channels;

use App\Domains\Notifications\Jobs\SendPush;
use Illuminate\Notifications\Notification;

/**
 * The push half of a notification. Nothing is sent here: the job is queued with the id of the
 * database row the `database` channel has just written, once the transaction around it commits.
 */
final class PushChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        // Laravel gives every notification its id before any channel sees it.
        if (is_string($notification->id)) {
            SendPush::dispatch($notification->id)->afterCommit();
        }
    }
}
