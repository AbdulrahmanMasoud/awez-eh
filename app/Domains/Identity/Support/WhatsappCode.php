<?php

declare(strict_types=1);

namespace App\Domains\Identity\Support;

use App\Support\Text\ArabicNormalizer;

/**
 * Finds the confirmation code in a WhatsApp message: the first run of exactly `length` digits
 * that stands alone, typed in Western or Arabic-Indic digits. A longer number (a phone number, an
 * order number) is not a code.
 */
final readonly class WhatsappCode
{
    public function __construct(private int $length) {}

    public function find(string $text): ?string
    {
        $normalized = new ArabicNormalizer()->normalize($text);

        if (preg_match('/(?<!\d)\d{'.$this->length.'}(?!\d)/', $normalized, $matches) !== 1) {
            return null;
        }

        return $matches[0];
    }
}
