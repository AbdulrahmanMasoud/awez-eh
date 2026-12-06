<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Contracts;

use BackedEnum;

/**
 * One of the reasons a moderator picks from a list when refusing something (ReasonList). An enum
 * case whose value is the form's key and whose label is what the owner reads, in their language.
 */
interface ListedReason extends BackedEnum
{
    public function label(?string $locale = null): string;
}
