<?php

declare(strict_types=1);

namespace App\Support\Text;

/**
 * pg_trgm's similarity of two words, in PHP, for short lists held in memory (the names of
 * trades, categories and districts): the share of three-letter pieces the words have in common.
 * A word is padded as pg_trgm pads it, two spaces before and one after. Pure.
 */
final class TrigramSimilarity
{
    private const int LENGTH = 3;

    public static function between(string $first, string $second): float
    {
        $one = self::trigrams($first);
        $two = self::trigrams($second);

        if ($one === [] || $two === []) {
            return 0.0;
        }

        $common = count(array_intersect_key($one, $two));

        return $common / (count($one) + count($two) - $common);
    }

    /**
     * @return array<string, true>
     */
    private static function trigrams(string $word): array
    {
        if ($word === '') {
            return [];
        }

        $padded = '  '.$word.' ';
        $trigrams = [];

        for ($start = 0, $last = mb_strlen($padded) - self::LENGTH; $start <= $last; $start++) {
            $trigrams[mb_substr($padded, $start, self::LENGTH)] = true;
        }

        return $trigrams;
    }
}
