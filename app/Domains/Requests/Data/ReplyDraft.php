<?php

declare(strict_types=1);

namespace App\Domains\Requests\Data;

use Brick\Money\Money;
use Spatie\LaravelData\Data;

/**
 * What a reply says: its text and, if the replier names one, a price.
 */
final class ReplyDraft extends Data
{
    /** The shortest and the longest a reply's text may be, for the API and for the panel. */
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 1000;

    public function __construct(
        public readonly string $body,
        public readonly ?Money $offeredPrice,
    ) {}
}
