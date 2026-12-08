<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domains\Identity\Actions\ListBlockedUsers;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Identity\BlockedUserResource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Blocking
 */
final class ListBlockedUsersController extends Controller
{
    /**
     * Accounts I blocked
     *
     * The latest first, 20 a page.
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"user_id": "019abf3c-7d2e-7a41-9c5b-2f8e1d6a4b31", "name": "محمود عبد الله", "avatar_url": null, "blocked_at": "2026-12-09T10:00:00Z"}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/blocks", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListBlockedUsers $listBlockedUsers): AnonymousResourceCollection
    {
        return BlockedUserResource::collection($listBlockedUsers->handle($user));
    }
}
