<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * Removes NUL bytes from every string a client sends. PostgreSQL cuts a text at its first NUL,
 * so a title could pass its minimum length and be stored shorter; no text needs one.
 */
final class StripNullBytes extends TransformsRequest
{
    #[\Override]
    protected function transform($key, $value): mixed
    {
        return is_string($value) ? str_replace("\0", '', $value) : $value;
    }
}
