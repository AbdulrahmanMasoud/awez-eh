<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Identity\Exceptions\PhoneRequired;
use App\Domains\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After auth:sanctum, on what an account does to reach other people or to prepare a listing
 * (asking for an owner's number, answering a request, uploading a photo): an account without a
 * confirmed number only reads, until it confirms one or an admin confirms it (DECISIONS 155).
 * Adding a listing, a request or a claim asks the same in its own Action.
 */
final class EnsurePhoneIsConfirmed
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->needsPhone()) {
            throw new PhoneRequired;
        }

        return $next($request);
    }
}
