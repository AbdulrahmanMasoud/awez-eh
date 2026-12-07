<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domains\Requests\Actions\CloseRequest;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Support\RequestRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Requests\CloseRequestRequest;
use App\Http\Resources\V1\Requests\RequestResource;

/**
 * @group Requests
 */
final class CloseRequestController extends Controller
{
    /**
     * Close a request
     *
     * The owner closes their request: it leaves every feed and takes no more replies; the replies
     * it has stay on its page. The owner's only.
     *
     * @urlParam serviceRequest string required The request's id. Example: 019ac6a0-11aa-7b22-8c33-4d55e66f7a01
     *
     * @response {"data": {"id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "area": "services", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "place_category": null, "body": "محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.", "budget": {"amount": "500.00", "currency": "EGP"}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}, "status": "closed", "expires_at": "2026-12-15T09:00:00Z", "photos": [], "requester": {"name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "mine": true, "created_at": "2026-12-08T09:00:00Z", "replies_count": 1, "views_count": 3, "closed_at": "2026-12-08T11:00:00Z", "allowed_actions": []}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="request_not_open" {"message": "الطلب ده اتقفل أو مدته خلصت.", "code": "request_not_open", "errors": {}}
     */
    public function __invoke(CloseRequestRequest $request, CloseRequest $closeRequest): RequestResource
    {
        return new RequestResource($closeRequest->handle($request->content(ServiceRequest::class))->load(RequestRelations::SHOWN));
    }
}
