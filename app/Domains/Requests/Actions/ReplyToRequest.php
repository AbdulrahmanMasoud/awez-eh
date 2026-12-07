<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Data\ReplyDraft;
use App\Domains\Requests\Exceptions\AlreadyReplied;
use App\Domains\Requests\Exceptions\RequestNotOpen;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Notifications\NewReplyToRequest;
use Illuminate\Support\Facades\DB;

/**
 * An account answers an open request, once (a unique key per request and account; the reply is
 * edited afterwards through UpdateReply). The request's row is locked while its `replies_count`
 * is counted up, and its owner is told once the reply is committed. Who may reply is the
 * policy's: a matched account, or anyone signed in for a public request, never the owner.
 */
final readonly class ReplyToRequest
{
    public function handle(ServiceRequest $request, User $replier, ReplyDraft $draft): RequestReply
    {
        $reply = DB::transaction(function () use ($request, $replier, $draft): RequestReply {
            $locked = ServiceRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen() || $locked->isHidden()) {
                throw new RequestNotOpen;
            }

            if ($locked->replies()->where('user_id', $replier->id)->exists()) {
                throw new AlreadyReplied;
            }

            $reply = new RequestReply(['body' => $draft->body, 'offered_price' => $draft->offeredPrice]);
            $reply->forceFill(['request_id' => $locked->id, 'user_id' => $replier->id])->save();

            // Not an edit of the request: its updated_at stays as it is.
            ServiceRequest::query()->whereKey($locked->id)->toBase()->increment('replies_count');

            return $reply;
        });

        $request->user?->notify(new NewReplyToRequest($request->id, $reply->id));

        return $reply;
    }
}
