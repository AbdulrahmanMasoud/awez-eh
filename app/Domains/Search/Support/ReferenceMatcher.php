<?php

declare(strict_types=1);

namespace App\Domains\Search\Support;

use App\Support\Search\SearchVocabulary;
use App\Support\Text\TrigramSimilarity;

/**
 * Matches what a resident typed against short lists of names held in memory, by the rule the
 * database uses for content: a typed word matches a name's word when they are at least as
 * similar as the threshold (pg_trgm's measure). A word still being typed matches the name it
 * begins. Pure: no I/O.
 */
final readonly class ReferenceMatcher
{
    /** A typed word that is a whole word of the name. */
    private const float EXACT = 1.0;

    /** A typed word that begins a word of the name: nearly as good, and what typing looks like. */
    private const float PREFIX = 0.9;

    /** The article most Arabic names begin with, which people leave out when they type. */
    private const string ARTICLE = 'ال';

    public function __construct(private float $threshold) {}

    /**
     * The names that match, best first, then in the order they were given.
     *
     * @param  list<string>  $typed  Normalized words.
     * @param  list<ReferenceName>  $names
     * @param  bool  $everyWord  Whether each typed word must match (suggestions), or any (search).
     * @return list<ReferenceName>
     */
    public function matching(array $typed, array $names, bool $everyWord): array
    {
        if ($typed === []) {
            return [];
        }

        $scored = [];

        foreach ($names as $position => $name) {
            $score = $this->score($typed, $name->words, $everyWord);

            if ($score !== null) {
                $scored[] = [$score, $position, $name];
            }
        }

        usort($scored, static fn (array $one, array $two): int => [$two[0], $one[1]] <=> [$one[0], $two[1]]);

        return array_map(static fn (array $entry): ReferenceName => $entry[2], $scored);
    }

    /**
     * The sum of each typed word's best similarity with the name's words, or null when the name
     * does not match.
     *
     * @param  list<string>  $typed
     * @param  list<string>  $words
     */
    private function score(array $typed, array $words, bool $everyWord): ?float
    {
        $sum = 0.0;
        $matched = 0;

        foreach ($typed as $typedWord) {
            $best = 0.0;

            foreach ($words as $word) {
                $best = max($best, $this->similarity($typedWord, $word));
            }

            if ($best >= $this->threshold) {
                $matched++;
                $sum += $best;
            }
        }

        if ($matched === 0 || ($everyWord && $matched < count($typed))) {
            return null;
        }

        return $sum;
    }

    /**
     * Compared without the article on either side: every name that has it would otherwise look a
     * little like every typed word that has it.
     */
    private function similarity(string $typed, string $word): float
    {
        $typedBare = $this->withoutArticle($typed);
        $bare = $this->withoutArticle($word);

        return match (true) {
            $typed === $word, $typedBare === $bare => self::EXACT,
            str_starts_with($word, $typed), str_starts_with($bare, $typedBare) => self::PREFIX,
            default => $this->spelledAlike($typedBare, $bare),
        };
    }

    /**
     * The words' similarity, or none when their lengths are far apart and they are not half
     * alike: the rule search itself applies to the words it knows (SearchVocabulary).
     */
    private function spelledAlike(string $typed, string $word): float
    {
        $similarity = TrigramSimilarity::between($typed, $word);
        $far = abs(mb_strlen($typed) - mb_strlen($word)) >= SearchVocabulary::FAR_LENGTHS;

        return $far && $similarity < SearchVocabulary::FAR_LENGTHS_THRESHOLD ? 0.0 : $similarity;
    }

    /** The word without its article, unless the article is all there is. */
    private function withoutArticle(string $word): string
    {
        return str_starts_with($word, self::ARTICLE) && $word !== self::ARTICLE ? mb_substr($word, mb_strlen(self::ARTICLE)) : $word;
    }
}
