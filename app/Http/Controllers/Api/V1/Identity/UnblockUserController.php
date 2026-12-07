<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domains\Identity\Actions\UnblockUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Identity\BlockUserRequest;
use Illuminate\Http\Response;

/**
 * @group Blocking
 */
final class UnblockUserController extends Controller
{
    /**
     * Lift a block
     *
     * Lifting a block that is not there changes nothing.
     *
     * @urlParam user string required The account's id. Example: 019abf3c-7d2e-7a41-9c5b-2f8e1d6a4b31
     *
     * @response 204
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(BlockUserRequest $request, string $user, UnblockUser $unblockUser): Response
    {
        $unblockUser->handle($request->account(), $user);

        return response()->noContent();
    }
}
