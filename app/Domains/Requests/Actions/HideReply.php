<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * A reply leaves the request's owner's sight: because enough residents reported it (no
 * moderator yet), or because a moderator decided so, with a reason that is logged. Its author
 * still reads it. The request's count of replies follows, in the same transaction.
 */
final readonly class HideReply
{
    public function handle(RequestReply $reply, ?User $moderator = null, ?string $reason = null): RequestReply
    {
        return DB::transaction(function () use ($reply, $moderator, $reason): RequestReply {
            $locked = RequestReply::query()->whereKey($reply->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isHidden()) {
                $locked->forceFill(['hidden_at' => Date::now()])->save();
                ServiceRequest::query()->whereKey($locked->request_id)->where('replies_count', '>', 0)->toBase()->decrement('replies_count');
            }

            if ($moderator instanceof User) {
                AdminLog::record('reply_hidden', $locked, $moderator, $reason);
            }

            return $locked;
        });
    }
}
