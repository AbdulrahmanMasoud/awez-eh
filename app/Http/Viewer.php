<?php

declare(strict_types=1);

namespace App\Http;

use App\Domains\Identity\Models\User;
use Illuminate\Http\Request;

/**
 * Who is asking, on a public route that also answers guests: the account of the token the
 * request came with, or null. Public routes carry no auth middleware, so the guard is named.
 */
final class Viewer
{
    public static function of(Request $request): ?User
    {
        $user = $request->user('sanctum');

        return $user instanceof User ? $user : null;
    }
}
