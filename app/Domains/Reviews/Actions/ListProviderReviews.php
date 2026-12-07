<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Actions;

use App\Domains\Reviews\Models\Review;
use App\Domains\Services\Models\Provider;
use Illuminate\Contracts\Pagination\CursorPaginator;

/**
 * A craftsman's reviews as everyone reads them: newest first, without the hidden ones.
 */
final readonly class ListProviderReviews
{
    public const int PER_PAGE = 20;

    /**
     * @return CursorPaginator<int, Review>
     */
    public function handle(Provider $provider): CursorPaginator
    {
        return Review::query()
            ->where('reviewable_type', $provider->getMorphClass())
            ->where('reviewable_id', $provider->id)
            ->where('is_hidden', false)
            ->with(['reviewer', 'reviewable'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE);
    }
}
