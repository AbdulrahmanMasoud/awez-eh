<?php

declare(strict_types=1);

namespace App\Domains\Requests\Support;

use App\Domains\RealEstate\Enums\PropertyPurpose;

/**
 * Whether a real-estate request says it wants to rent or to buy, read from its normalized text
 * (ArabicNormalizer). A request that says neither, or both, is shown to owners of either kind.
 */
final class PurposeInBody
{
    /** Stems as they read after normalization: إيجار, أأجر, استأجر, تأجير; بيع, شراء, أشتري, تمليك. */
    private const array RENT = ['ايجار', 'اجار', 'ااجر', 'استاجر', 'تاجير', 'rent'];

    private const array SALE = ['بيع', 'شراء', 'اشتري', 'نشتري', 'تمليك', 'buy', 'sale'];

    public static function find(string $normalizedBody): ?PropertyPurpose
    {
        $text = mb_strtolower($normalizedBody);
        $rent = self::holds($text, self::RENT);
        $sale = self::holds($text, self::SALE);

        return match (true) {
            $rent && ! $sale => PropertyPurpose::Rent,
            $sale && ! $rent => PropertyPurpose::Sale,
            default => null,
        };
    }

    /**
     * @param  list<string>  $stems
     */
    private static function holds(string $text, array $stems): bool
    {
        // At the start of a word, after "and" or an article at most: حي الربيع is not a sale.
        return preg_match('/(?<!\p{L})و?(?:لل|ال|ل|ب)?(?:'.implode('|', $stems).')/u', $text) === 1;
    }
}
