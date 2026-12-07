<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Support;

/**
 * What is kept of a comment or an answer: trimmed, and nothing at all when it is only spaces. Pure.
 */
final class ReviewText
{
    public static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
