<?php

declare(strict_types=1);

namespace App\Domains\Search\Actions;

use App\Domains\Search\Enums\SearchArea;
use App\Support\Search\ListSearch;
use App\Support\Search\SearchHits;
use App\Support\Search\TextSearch;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;

/**
 * The `q` of a public list: the best matches among the rows the list's filters allow, through
 * Scout (TextSearch), counted once as a search of that area. The list reads the rows itself.
 */
final readonly class SearchForList
{
    public function __construct(private TextSearch $textSearch, private RecordSearch $recordSearch) {}

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @param  Closure(Builder<TModel>): mixed  $filters
     */
    public function handle(string $model, SearchArea $area, ListSearch $search, Closure $filters): SearchHits
    {
        $hits = $this->textSearch->hits($model, $search->term, Config::integer('awez.search.max_hits'), $filters);

        if ($search->firstPage) {
            $this->recordSearch->handle($area, $search->term, $hits->total, $search->searcher);
        }

        return $hits;
    }
}
