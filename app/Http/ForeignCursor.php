<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Validation\ValidationException;
use Throwable;
use UnexpectedValueException;

/**
 * A cursor taken from one order of a list and sent with another: the paginator cannot find the
 * column it sorts by in it and throws. That is the client's mistake, so it becomes a validation
 * error on `cursor`; any other UnexpectedValueException stays what it is.
 */
final class ForeignCursor
{
    /** How Laravel's cursor paginator starts its message (AbstractCursorPaginator::getParameterForItem). */
    private const string PAGINATOR_MESSAGE = 'Unable to find parameter [';

    public static function asValidationError(UnexpectedValueException $exception): Throwable
    {
        if (! str_starts_with($exception->getMessage(), self::PAGINATOR_MESSAGE)) {
            return $exception;
        }

        $message = __('errors.invalid_cursor');

        return ValidationException::withMessages(['cursor' => [is_string($message) ? $message : 'errors.invalid_cursor']]);
    }
}
