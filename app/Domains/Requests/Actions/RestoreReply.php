<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Support\Facades\DB;

/**
 * A moderator looked at a hidden reply and found nothing wrong: the request's owner reads it
 * again, and it counts again. Logged with who did it.
 */
final readonly class RestoreReply
{
    public function handle(RequestReply $reply, User $moderator): RequestReply
    {
        return DB::transaction(function () use ($reply, $moderator): RequestReply {
            $locked = RequestReply::query()->whereKey($reply->id)->lockForUpdate()->firstOrFail();

            if ($locked->isHidden()) {
                $locked->forceFill(['hidden_at' => null])->save();
                ServiceRequest::query()->whereKey($locked->request_id)->toBase()->increment('replies_count');
                AdminLog::record('reply_restored', $locked, $moderator);
            }

            return $locked;
        });
    }
}
