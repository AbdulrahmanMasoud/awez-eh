<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Support\RequestRelations;
use Illuminate\Contracts\Pagination\CursorPaginator;

/**
 * A resident's own requests, in every status, newest first.
 */
final readonly class ListOwnRequests
{
    public const int PAGE_SIZE = 20;

    /**
     * @return CursorPaginator<int, ServiceRequest>
     */
    public function handle(User $owner): CursorPaginator
    {
        return $owner->serviceRequests()
            ->with(RequestRelations::SHOWN)
            ->orderByDesc('id')
            ->cursorPaginate(self::PAGE_SIZE);
    }
}
