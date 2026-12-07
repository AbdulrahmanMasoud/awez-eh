<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Support\RequestRelations;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The open requests matched to an account, newest first, each with the account's own reply if it
 * wrote one. Reading a page marks its requests seen by this account, and each request's
 * `views_count` counts a matched account once, the first time.
 */
final readonly class ListRequestsForMe
{
    /**
     * @return CursorPaginator<int, ServiceRequest>
     */
    public function handle(User $user): CursorPaginator
    {
        $page = ServiceRequest::query()
            ->shownTo($user)
            ->whereHas('matches', fn (Builder $matches) => $matches->where('user_id', $user->id))
            ->with([
                ...RequestRelations::SHOWN,
                'replies' => fn (HasMany $replies) => $replies->where('user_id', $user->id)->with(RequestRelations::REPLIER),
                'matches' => fn (HasMany $matches) => $matches->where('user_id', $user->id),
            ])
            ->orderByDesc('id')
            ->cursorPaginate(ListOwnRequests::PAGE_SIZE);

        $this->markSeen($user, array_values(array_map(fn (ServiceRequest $request): string => $request->id, $page->items())));

        return $page;
    }

    /**
     * One UPDATE claims the matches not seen yet and says which they were, so two readings at
     * once count a view once.
     *
     * @param  list<string>  $requestIds
     */
    private function markSeen(User $user, array $requestIds): void
    {
        if ($requestIds === []) {
            return;
        }

        DB::transaction(function () use ($user, $requestIds): void {
            $first = RequestMatch::query()
                ->where('user_id', $user->id)
                ->whereIn('request_id', $requestIds)
                ->whereNull('seen_at')
                ->lockForUpdate()
                ->pluck('request_id')
                ->all();

            if ($first === []) {
                return;
            }

            RequestMatch::query()->where('user_id', $user->id)->whereIn('request_id', $first)->toBase()->update(['seen_at' => Date::now()]);
            // Not an edit of the request: its updated_at stays as it is.
            ServiceRequest::query()->whereIn('id', $first)->toBase()->increment('views_count');
        });
    }
}
