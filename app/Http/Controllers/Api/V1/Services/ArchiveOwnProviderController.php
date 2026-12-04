<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Services;

use App\Domains\Services\Actions\ArchiveProvider;
use App\Domains\Services\Support\ProviderRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Services\OwnProviderRequest;
use App\Http\Resources\V1\Services\OwnProviderResource;

/**
 * @group Craftsmen
 */
final class ArchiveOwnProviderController extends Controller
{
    /**
     * Close my profile
     *
     * Closes the profile for good: it leaves the public list, is not edited any more, and the
     * account cannot open another through the app. To stop for a while, pause it instead.
     *
     * @response {"data": {"id": "019ac3a0-11aa-7b22-8c33-9d44e55f6a7b", "status": "archived", "allowed_actions": []}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="action_not_allowed" {"message": "مينفعش تعمل كده دلوقتي. شوف الحاجات المسموحة.", "code": "action_not_allowed", "errors": {"allowed_actions": ["pause", "archive"]}}
     */
    public function __invoke(OwnProviderRequest $request, ArchiveProvider $archiveProvider): OwnProviderResource
    {
        return new OwnProviderResource($archiveProvider->handle($request->provider(), $request->account())->load(ProviderRelations::SHOWN));
    }
}
