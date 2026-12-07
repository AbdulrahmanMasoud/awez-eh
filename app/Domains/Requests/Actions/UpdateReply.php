<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Requests\Data\ReplyDraft;
use App\Domains\Requests\Exceptions\RequestNotOpen;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Support\Facades\DB;

/**
 * A replier changes their own reply while the request is open: the text, the price, or taking
 * the price away. The owner is not told again. Whose reply it is is the policy's.
 */
final readonly class UpdateReply
{
    public function handle(RequestReply $reply, ReplyDraft $draft): RequestReply
    {
        return DB::transaction(function () use ($reply, $draft): RequestReply {
            $request = ServiceRequest::query()->whereKey($reply->request_id)->lockForUpdate()->firstOrFail();

            if (! $request->isOpen()) {
                throw new RequestNotOpen;
            }

            $reply->fill(['body' => $draft->body, 'offered_price' => $draft->offeredPrice])->save();

            return $reply;
        });
    }
}
