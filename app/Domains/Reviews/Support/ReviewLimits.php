<?php

declare(strict_types=1);

namespace App\Domains\Reviews\Support;

/**
 * The bounds of a review: its stars and the length of its words.
 */
final class ReviewLimits
{
    public const int MIN_RATING = 1;

    public const int MAX_RATING = 5;

    /** The most a comment, an answer or a moderator's reason may be. */
    public const int MAX_LENGTH = 1000;
}
