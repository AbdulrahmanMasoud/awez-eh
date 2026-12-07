<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domains\Identity\Actions\BlockUser;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Identity\BlockUserRequest;
use App\Http\Resources\V1\Identity\BlockedUserResource;

/**
 * @group Blocking
 */
final class BlockUserController extends Controller
{
    /**
     * Block an account
     *
     * From now on the caller sees none of this account's requests, replies and listings, and it
     * can no longer answer the caller's requests, book with them or ask for their number. It is
     * not told. The id comes from a listing's `advertiser.id`, a request's `requester.id` or a
     * reply's `replier.id`. Blocking twice changes nothing.
     *
     * @urlParam user string required The account's id. Example: 019abf3c-7d2e-7a41-9c5b-2f8e1d6a4b31
     *
     * @response {"data": {"user_id": "019abf3c-7d2e-7a41-9c5b-2f8e1d6a4b31", "name": "محمود عبد الله", "avatar_url": null, "blocked_at": "2026-12-09T10:00:00Z"}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 422 scenario="cannot_block" {"message": "مينفعش تحظر الحساب ده.", "code": "cannot_block", "errors": {}}
     */
    public function __invoke(BlockUserRequest $request, User $user, BlockUser $blockUser): BlockedUserResource
    {
        return new BlockedUserResource($blockUser->handle($request->account(), $user)->load('blocked.media'));
    }
}
