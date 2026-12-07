<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Domains\Requests\Enums\ContactDetail;
use App\Domains\Requests\Support\ContactFilter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses a text that holds a phone number or a link (ContactFilter), with a message that says
 * which and where contact happens instead. For what residents write to each other in the open:
 * requests and replies.
 */
final class NoContactDetails implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $found = is_string($value) ? ContactFilter::find($value) : null;

        if ($found instanceof ContactDetail) {
            $fail("requests.validation.no_{$found->value}")->translate();
        }
    }
}
