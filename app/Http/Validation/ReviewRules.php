<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Domains\Reviews\Support\ReviewLimits;

/**
 * The rules a review's rating, comment and answer share. A review is public and nobody reads it
 * first, so its words pass the same filter as a request's: no phone numbers, no links.
 */
final class ReviewRules
{
    public const int REPLY_MIN_LENGTH = 2;

    /**
     * @return array<string, list<mixed>>
     */
    public static function review(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:'.ReviewLimits::MIN_RATING.','.ReviewLimits::MAX_RATING],
            'comment' => ['nullable', 'string', 'max:'.ReviewLimits::MAX_LENGTH, new NoContactDetails],
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function reply(): array
    {
        return ['required', 'string', 'min:'.self::REPLY_MIN_LENGTH, 'max:'.ReviewLimits::MAX_LENGTH, new NoContactDetails];
    }

    /**
     * @return array<string, string>
     */
    public static function attributeNames(): array
    {
        return [
            'rating' => (string) __('reviews.attributes.rating'),
            'comment' => (string) __('reviews.attributes.comment'),
            'reply' => (string) __('reviews.attributes.reply'),
        ];
    }
}
