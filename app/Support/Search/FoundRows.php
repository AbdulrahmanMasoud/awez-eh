<?php

declare(strict_types=1);

namespace App\Support\Search;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The best rows of a search, best first, and how many rows matched in all.
 *
 * @template TModel of Model
 */
final readonly class FoundRows
{
    /**
     * @param  Collection<int, TModel>  $rows
     */
    private function __construct(public Collection $rows, public int $total) {}

    /**
     * @return self<Model>
     */
    public static function none(): self
    {
        return new self(new Collection, 0);
    }

    /**
     * The rows read for the hits, put in the hits' order.
     *
     * @template TRow of Model
     *
     * @param  Collection<int, TRow>  $rows
     * @return self<TRow>
     */
    public static function inOrder(SearchHits $hits, Collection $rows): self
    {
        $places = array_flip($hits->keys);

        return new self(
            $rows->sortBy(static fn (Model $row): int => is_string($key = $row->getKey()) ? ($places[$key] ?? PHP_INT_MAX) : PHP_INT_MAX)->values(),
            $hits->total,
        );
    }
}
