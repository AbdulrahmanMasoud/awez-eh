<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Support\RequestRelations;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The requests an account replied to, in every status, newest request first, each with the
 * account's own reply and nobody else's. It is how a replier finds a request again once it left
 * the feeds: closed, expired, or a public one that scrolled away.
 */
final readonly class ListRepliedRequests
{
    /**
     * @return CursorPaginator<int, ServiceRequest>
     */
    public function handle(User $replier): CursorPaginator
    {
        return ServiceRequest::query()
            ->whereHas('replies', fn (Builder $replies) => $replies->where('user_id', $replier->id))
            ->with([
                ...RequestRelations::SHOWN,
                'replies' => fn (HasMany $replies) => $replies->where('user_id', $replier->id)->with(RequestRelations::REPLIER),
            ])
            ->orderByDesc('id')
            ->cursorPaginate(ListOwnRequests::PAGE_SIZE);
    }
}
