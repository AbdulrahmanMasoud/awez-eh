<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Data\OpenRequestFilters;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Support\RequestRelations;
use App\Domains\Search\Actions\SearchForList;
use App\Domains\Search\Enums\SearchArea;
use App\Support\Search\ListSearch;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The public feed: open requests of the areas nobody is matched to (marketplace and other),
 * newest first, for signed-in residents (not what reports hid, nor requests of an account with
 * a block between it and the reader), each with the reader's own reply if they wrote one.
 * With `q`, only what the search finds among the feed's own rows (through Scout, invariant 6):
 * the same filter that keeps services, places and real-estate requests out of the feed keeps
 * them out of its search.
 */
final readonly class ListOpenRequests
{
    public function __construct(private SearchForList $searchForList) {}

    /**
     * @return CursorPaginator<int, ServiceRequest>
     */
    public function handle(User $reader, OpenRequestFilters $filters): CursorPaginator
    {
        $query = $this->feed(ServiceRequest::query(), $filters, $reader);

        if ($filters->search instanceof ListSearch) {
            $hits = $this->searchForList->handle(ServiceRequest::class, SearchArea::Requests, $filters->search, fn (Builder $found): Builder => $this->feed($found, $filters, $reader));
            $query = ServiceRequest::query()->fromSub($query->foundBy($hits)->withRelevance($hits), 'requests')->orderBy('relevance_rank');
        } else {
            $query->orderByDesc('id');
        }

        return $query
            ->with([
                ...RequestRelations::SHOWN,
                'replies' => fn (HasMany $replies) => $replies->where('user_id', $reader->id)->with(RequestRelations::REPLIER),
            ])
            ->cursorPaginate(ListOwnRequests::PAGE_SIZE);
    }

    /**
     * @param  Builder<ServiceRequest>  $query
     * @return Builder<ServiceRequest>
     */
    private function feed(Builder $query, OpenRequestFilters $filters, User $reader): Builder
    {
        $areas = $filters->area instanceof RequestArea && $filters->area->isPublic() ? [$filters->area] : RequestArea::publicAreas();

        return $query
            ->shownTo($reader)
            ->whereIn($query->qualifyColumn('area'), $areas)
            ->when($filters->districtId, fn (Builder $query) => $query->where($query->qualifyColumn('district_id'), $filters->districtId));
    }
}
