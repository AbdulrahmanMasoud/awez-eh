<?php

declare(strict_types=1);

namespace App\Support\Text;

/**
 * The words search compares, of a stored text or of a term a resident types: normalized
 * (invariant 6), without punctuation, and without words under three letters. Arabic text is
 * full of two-letter words (`من`, `في`, `لا`), and a short word matches every longer word that
 * begins like it (DECISIONS 39).
 *
 * Arabic writes the article and a few particles onto the word (`للإيجار`, `الشقة`, `بالتقسيط`),
 * and a word with them is little like the word alone once a letter is also mistyped, while every
 * word with the article looks a little like every other. So a stored text and a term both hold
 * such a word bare: `ايجار` then meets `ايجار`, and a typo of it still does. A lone `و` ("and") written onto a word is left:
 * too many words begin with that letter (`واسعة`, `ورشة`) to cut it safely.
 *
 * Pure: the same input always gives the same output.
 */
final class SearchText
{
    public const int MIN_WORD_LENGTH = 3;

    /**
     * The article, alone and after the particles that join it (`و`, `ب`, `ف`, `ك`, and `ل`, which
     * swallows its alef), the longest first.
     */
    private const array PREFIXES = ['وال', 'بال', 'فال', 'كال', 'لل', 'ال'];

    /** Everything that is not a letter, a digit or a space separates words. */
    private const string SEPARATORS = '/[^\p{L}\p{M}\p{N}\s]+/u';

    /**
     * The searchable words of the texts, in their order.
     *
     * @return list<string>
     */
    public static function words(string ...$texts): array
    {
        return array_values(array_filter(
            self::allWords(...$texts),
            static fn (string $word): bool => mb_strlen($word) >= self::MIN_WORD_LENGTH,
        ));
    }

    /**
     * Every word of the texts, the short ones too, normalized and without punctuation: for what
     * is matched in memory while a resident is still typing, where two letters already say something.
     *
     * @return list<string>
     */
    public static function allWords(string ...$texts): array
    {
        // Normalized first: the marks it removes (a shadda, a tatweel) sit inside words, and must
        // not be taken for separators.
        $normalized = new ArabicNormalizer()->normalize(implode(' ', $texts));
        $words = preg_split('/\s+/u', (string) preg_replace(self::SEPARATORS, ' ', $normalized), flags: PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : $words;
    }

    /**
     * The words search compares: bare (without the article), each once, where it first comes.
     * Words are compared one by one, so a word said twice adds nothing.
     *
     * @return list<string>
     */
    public static function compared(string ...$texts): array
    {
        return array_values(array_unique(array_map(self::bare(...), self::words(...$texts))));
    }

    /** What a `search_text` column holds for the texts: the words search compares, parted by single spaces. */
    public static function of(string ...$texts): string
    {
        return implode(' ', self::compared(...$texts));
    }

    /**
     * A normalized word without the article or the particle written onto it, when what is left
     * is still a word search compares; else the word as it is.
     */
    public static function bare(string $word): string
    {
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($word, $prefix) && mb_strlen($word) - mb_strlen($prefix) >= self::MIN_WORD_LENGTH) {
                return mb_substr($word, mb_strlen($prefix));
            }
        }

        return $word;
    }
}
