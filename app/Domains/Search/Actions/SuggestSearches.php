<?php

declare(strict_types=1);

namespace App\Domains\Search\Actions;

use App\Domains\Search\Enums\SuggestionType;
use App\Domains\Search\Models\SearchedTerm;
use App\Domains\Search\Support\ReferenceMatcher;
use App\Domains\Search\Support\ReferenceName;
use App\Domains\Search\Support\ReferenceNames;
use App\Support\Text\SearchText;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;

/**
 * What to offer while a resident is still typing (GET /api/v1/search/suggest), from two letters
 * on: the trades, categories of places and districts whose name the text begins or resembles,
 * then terms people search often. Everything comes from the cache, so it answers at typing speed.
 *
 * A term is offered only once it was searched several times in the last days, found something,
 * and every word of it is a word some content holds (SearchVocabulary). Searched terms are text
 * residents wrote that no admin reviewed: a term with one matching word finds something whatever
 * its other words say, and a searcher counts again each day, so the counts alone would let anyone
 * write a line of their own into what everyone is offered.
 */
final readonly class SuggestSearches
{
    public const string TERMS_CACHE_KEY = 'search:top-terms';

    public const int MIN_LETTERS = 2;

    private const int SECONDS_PER_MINUTE = 60;

    /** Every word of the term is a word search knows. */
    private const string ONLY_KNOWN_WORDS = "not exists (select 1 from unnest(string_to_array(term, ' ')) as said(word)"
        .' where not exists (select 1 from search_words where search_words.word = said.word))';

    public function __construct(private ReferenceNames $referenceNames) {}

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
        ];

        // A term that only repeats a name is not offered beside it.
        $named = [];

        foreach ($names as $name) {
            $named[implode(' ', SearchText::allWords($name->nameAr))] = true;
            $named[implode(' ', SearchText::allWords($name->nameEn))] = true;
        }

        foreach ($this->topTerms() as $term) {
            if (! isset($named[$term->nameAr])) {
                $names[] = $term;
            }
        }

        $matcher = new ReferenceMatcher(Config::float('awez.search.similarity_threshold'));

        return array_slice($matcher->matching($words, $names, everyWord: true), 0, Config::integer('awez.search.suggestions'));
    }

    /**
     * @return list<ReferenceName>
     */
    private function topTerms(): array
    {
        /** @var list<string> $terms */
        $terms = Cache::remember(
            self::TERMS_CACHE_KEY,
            Config::integer('awez.search.terms.suggest_cached_minutes') * self::SECONDS_PER_MINUTE,
            fn (): array => SearchedTerm::query()
                ->where('searched_on', '>=', Date::now()->subDays(Config::integer('awez.search.terms.suggest_days'))->toDateString())
                ->where('results_count', '>', 0)
                ->whereRaw(self::ONLY_KNOWN_WORDS)
                ->groupBy('term')
                ->havingRaw('sum(count) >= ?', [Config::integer('awez.search.terms.suggest_min_count')])
                ->orderByRaw('sum(count) desc')
                ->orderBy('term')
                ->limit(Config::integer('awez.search.terms.suggest_limit'))
                ->pluck('term')
                ->map(static fn (mixed $term): string => is_string($term) ? $term : '')
                ->values()
                ->all(),
        );

        return array_map(
            static fn (string $term): ReferenceName => new ReferenceName(SuggestionType::Term, null, $term, $term, [], SearchText::allWords($term)),
            $terms,
        );
    }
}
