<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Enums\Concerns;

/**
 * For an enum of the reasons a moderator gives most, shown in a form beside free text. Its case
 * `other` stands for "none of these": then only the moderator's words are sent.
 */
trait ListsReasons
{
    abstract public function label(?string $locale = null): string;

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $reason): string => $reason->label(), self::cases()),
        );
    }

    /**
     * What the owner reads: the common reason in their language, then the moderator's words.
     */
    public static function compose(?string $reason, ?string $details, string $locale): string
    {
        $common = self::tryFrom((string) $reason);
        $details = trim((string) $details);

        $parts = array_filter([
            $common instanceof self && $common->value !== 'other' ? $common->label($locale) : '',
            $details,
        ], fn (string $part): bool => $part !== '');

        return implode(' ', $parts);
    }
}
