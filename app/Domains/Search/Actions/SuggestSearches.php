<?php

declare(strict_types=1);

namespace App\Domains\Search\Actions;

use App\Domains\Search\Support\PublishedNames;
use App\Domains\Search\Support\ReferenceMatcher;
use App\Domains\Search\Support\ReferenceName;
use App\Domains\Search\Support\ReferenceNames;
use App\Support\Text\SearchText;
use Illuminate\Support\Facades\Config;

/**
 * What to offer while a resident is still typing (GET /api/v1/search/suggest), from two letters
 * on: the trades, categories of places and districts whose name the text begins or resembles,
 * then published places and craftsmen by their names. Names only, all of them written or
 * approved by an admin: what residents searched for is never offered to others (the owner's
 * answer, DECISIONS 156). Everything comes from the cache, so it answers at typing speed.
 */
final readonly class SuggestSearches
{
    public const int MIN_LETTERS = 2;

    public function __construct(private ReferenceNames $referenceNames, private PublishedNames $publishedNames) {}

    /**
     * @return list<ReferenceName>
     */
    public function handle(string $typed): array
    {
        $words = SearchText::allWords($typed);

        if (mb_strlen(implode('', $words)) < self::MIN_LETTERS) {
            return [];
        }

        $names = [
            ...$this->referenceNames->trades(),
            ...$this->referenceNames->placeCategories(),
            ...$this->referenceNames->districts(),
            ...$this->publishedNames->all(),
        ];

        $matcher = new ReferenceMatcher(Config::float('awez.search.similarity_threshold'));

        return array_slice($matcher->matching($words, $names, everyWord: true), 0, Config::integer('awez.search.suggestions'));
    }
}
