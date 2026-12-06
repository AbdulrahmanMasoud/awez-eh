<?php

declare(strict_types=1);

namespace App\Support\Search;

/**
 * The `q` of a public list: the term, and whether this is the list's first page (a search is
 * counted once, not once a page).
 */
final readonly class ListSearch
{
    public function __construct(public SearchTerm $term, public bool $firstPage = true) {}
}
