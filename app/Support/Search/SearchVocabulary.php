<?php

declare(strict_types=1);

namespace App\Support\Search;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The words search knows (table `search_words`): every distinct word any `search_text` holds.
 * A typed word is compared with these, a few thousand short words, instead of with every row's
 * whole text: pg_trgm's comparison costs by the length of what it reads, and its index cannot
 * narrow a short word among long texts. The rows are then found by the words they hold.
 *
 * A word stays after the last row that held it is gone: it then finds nothing. The weekly
 * refill of the search texts forgets such words.
 */
final class SearchVocabulary
{
    /**
     * Two words whose lengths differ by this many letters or more are spellings of one another
     * only when they are at least half alike. At the plain threshold a long word matched every
     * short word that begins like it: `بيتزا` found `بيع` and `بيت`, so pizza found every house
     * for sale. A missing or an extra letter, and a swap, keep the lengths within one.
     */
    public const int FAR_LENGTHS = 2;

    public const float FAR_LENGTHS_THRESHOLD = 0.5;

    /** pg_trgm's setting behind `%`, set by the search for its own transaction. */
    public const string THRESHOLD_SETTING = 'pg_trgm.similarity_threshold';

    /**
     * Adds the words of search texts. Sorted, so two writers of the same words never wait on
     * each other in a circle.
     */
    public function remember(string ...$searchTexts): void
    {
        $words = self::words(...$searchTexts);

        if ($words === []) {
            return;
        }

        DB::insert('insert into search_words (word) select unnest(?::text[]) on conflict do nothing', [self::array($words)]);
    }

    /**
     * Forgets every word but these, which a reading of every search text found. A word first met
     * after that reading began is kept: a row saved meanwhile may hold it.
     *
     * @param  list<string>  $words
     */
    public function keepOnly(array $words, CarbonInterface $readingBegan): int
    {
        return DB::delete(
            'delete from search_words where not (word = any(?::text[])) and created_at < ?',
            [self::array($words), $readingBegan->toDateTimeString()],
        );
    }

    /**
     * For each typed word, the known words at least as similar as the threshold (and half alike
     * when their lengths are far apart), the nearest first, a few at most, each with its
     * similarity. A typed word nothing resembles is absent.
     * Asked inside a transaction that set THRESHOLD_SETTING.
     *
     * @param  list<string>  $typed
     * @return array<string, array<string, float>>
     */
    public function forms(array $typed, int $limit): array
    {
        $rows = DB::select(
            'select term, word, similarity from ('
            .'select typed.word as term, known.word as word, similarity(typed.word, known.word) as similarity,'
            .' row_number() over (partition by typed.word order by similarity(typed.word, known.word) desc, known.word) as place'
            .' from unnest(?::text[]) as typed(word) join search_words as known on known.word % typed.word'
            .' where abs(char_length(known.word) - char_length(typed.word)) < ? or similarity(typed.word, known.word) >= ?'
            .') as forms where place <= ? order by term, place',
            [self::array($typed), self::FAR_LENGTHS, self::FAR_LENGTHS_THRESHOLD, $limit],
        );

        $forms = [];

        foreach ($rows as $row) {
            $form = (array) $row;
            $term = $form['term'] ?? null;
            $word = $form['word'] ?? null;
            $similarity = $form['similarity'] ?? null;

            if (is_string($term) && is_string($word) && is_numeric($similarity)) {
                $forms[$term][$word] = (float) $similarity;
            }
        }

        return $forms;
    }

    /**
     * The distinct words of search texts, in order.
     *
     * @return list<string>
     */
    public static function words(string ...$searchTexts): array
    {
        $words = array_unique(array_filter(explode(' ', implode(' ', $searchTexts)), static fn (string $word): bool => $word !== ''));
        sort($words);

        return $words;
    }

    /**
     * A PostgreSQL array of words. They are letters and digits (SearchText), quoted so that a
     * word spelled like a keyword of the array syntax stays a word.
     *
     * @param  list<string>  $words
     */
    public static function array(array $words): string
    {
        return '{'.implode(',', array_map(static fn (string $word): string => '"'.addcslashes($word, '"\\').'"', $words)).'}';
    }
}
