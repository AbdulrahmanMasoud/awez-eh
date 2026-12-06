<?php

declare(strict_types=1);

namespace App\Support\Search;

use App\Support\Text\SearchText;

/**
 * What a resident typed, as search compares it: the normalized words of three letters and up
 * (invariant 6, DECISIONS 39), without the article written onto them (SearchText::bare), each
 * once, the first few only. A term with no such word is empty: it finds nothing, never everything.
 */
final readonly class SearchTerm
{
    /** More words add cost and little meaning: a search box holds a few words. */
    public const int MAX_WORDS = 6;

    /** The longest text a search box sends. */
    public const int MAX_LENGTH = 100;

    /**
     * @param  list<string>  $words
     */
    private function __construct(public array $words) {}

    public static function from(string $typed): self
    {
        return new self(array_slice(array_values(array_unique(array_map(SearchText::bare(...), SearchText::words($typed)))), 0, self::MAX_WORDS));
    }

    public function isEmpty(): bool
    {
        return $this->words === [];
    }

    /** The term an engine receives. */
    public function text(): string
    {
        return implode(' ', $this->words);
    }
}
