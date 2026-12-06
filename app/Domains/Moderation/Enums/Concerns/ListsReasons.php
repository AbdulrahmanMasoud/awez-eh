<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Enums\Concerns;

use App\Domains\Moderation\Contracts\ListedReason;
use App\Domains\Moderation\Support\ReasonList;

/**
 * For an enum of the reasons a moderator gives most, shown in a form beside free text. Its case
 * `other` stands for "none of these": then only the moderator's words are sent.
 *
 * @phpstan-require-implements ListedReason
 */
trait ListsReasons
{
    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return new ReasonList(self::cases())->options();
    }

    /**
     * What the owner reads: the common reason in their language, then the moderator's words.
     */
    public static function compose(?string $reason, ?string $details, string $locale): string
    {
        return new ReasonList(self::cases())->compose($reason, $details, $locale);
    }
}
