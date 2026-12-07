<?php

declare(strict_types=1);

namespace App\Support\Search;

/**
 * What a search found: the keys of the best matches, best first, and how many rows matched in all.
 */
final readonly class SearchHits
{
    /**
     * @param  list<string>  $keys
     */
    public function __construct(public array $keys, public int $total) {}

    public static function none(): self
    {
        return new self([], 0);
    }
}
