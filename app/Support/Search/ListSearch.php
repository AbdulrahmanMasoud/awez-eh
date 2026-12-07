<?php

declare(strict_types=1);

namespace App\Support\Search;

/**
 * The `q` of a public list: the term, whether this is the list's first page (a search is
 * counted once, not once a page), and who searches, as the count tells one searcher from another
 * (an account or an address; never stored).
 */
final readonly class ListSearch
{
    public function __construct(public SearchTerm $term, public bool $firstPage = true, public ?string $searcher = null) {}
}
