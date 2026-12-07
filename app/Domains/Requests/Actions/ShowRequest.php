<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\Blocks;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Support\RequestRelations;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * A request's page. Its owner gets every reply, oldest first, but those
 * reports hid and those of accounts the owner blocked. Anyone else the policy let in gets
 * only their own reply: replies are private (DECISIONS 46). A reader of a public request counts
 * as a view once; a matched account's view is counted by its feed (ListRequestsForMe) or here,
 * whichever comes first.
 */
final readonly class ShowRequest
{
    public function handle(ServiceRequest $request, User $reader): ServiceRequest
    {
        $own = $request->isOwnedBy($reader);

        if (! $own) {
            $this->countView($request, $reader);
        }

        return $request->refresh()->load([
            ...RequestRelations::SHOWN,
            'replies' => function (HasMany $replies) use ($own, $reader): void {
                if ($own) {
                    // Not the replies reports hid, nor those of accounts the owner blocked.
                    $replies->whereNull('hidden_at');
                    Blocks::hideBlockedBy($replies->getQuery(), $reader);
                } else {
                    $replies->where('user_id', $reader->id);
                }

                $replies->with(RequestRelations::REPLIER)->orderBy('id');
            },
        ]);
    }

    private function countView(ServiceRequest $request, User $reader): void
    {
        $first = $request->isPublic()
            // add() writes only if the key is missing, atomically; the key outlives the request.
            ? Cache::add("request-view:{$request->id}:{$reader->id}", true, $request->expires_at->addDay())
            : $request->matches()->where('user_id', $reader->id)->whereNull('seen_at')->toBase()->update(['seen_at' => Date::now()]) === 1;

        if ($first) {
            // Not an edit: the row's updated_at stays as it is.
            ServiceRequest::query()->whereKey($request->id)->toBase()->increment('views_count');
        }
    }
}
