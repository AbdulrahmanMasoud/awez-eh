<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Services;

use App\Domains\Services\Actions\SubmitProvider;
use App\Domains\Services\Support\ProviderRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Services\OwnProviderRequest;
use App\Http\Resources\V1\Services\OwnProviderResource;

/**
 * @group Craftsmen
 */
final class SubmitOwnProviderController extends Controller
{
    /**
     * Send my profile to review
     *
     * A draft, or a rejected profile changed since, goes to the moderators' queue. When the profile's
     * status does not allow it, the answer lists what is allowed (`action_not_allowed`).
     *
     * @response {"data": {"id": "019ac3a0-11aa-7b22-8c33-9d44e55f6a7b", "status": "pending_review", "allowed_actions": ["archive"]}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="action_not_allowed" {"message": "مينفعش تعمل كده دلوقتي. شوف الحاجات المسموحة.", "code": "action_not_allowed", "errors": {"allowed_actions": ["pause", "archive"]}}
     */
    public function __invoke(OwnProviderRequest $request, SubmitProvider $submitProvider): OwnProviderResource
    {
        return new OwnProviderResource($submitProvider->handle($request->provider(), $request->account())->load(ProviderRelations::SHOWN));
    }
}
