<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Actions\ShowRequest;
use App\Domains\Requests\Models\ServiceRequest;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Requests\RequestResource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Gate;

/**
 * @group Requests
 */
final class ShowRequestController extends Controller
{
    /**
     * A request
     *
     * For its owner: the request with every reply (`replies`), oldest first. For an account it
     * was matched to, or any signed-in resident when it is a `marketplace` or `other` request,
     * while it is open: the request with `my_reply`, the account's own reply only. Replies are
     * private: a replier never sees another's. To anyone else the request does not exist.
     *
     * The example shows every field either reader can get: the owner's (`replies`, the counts,
     * `hidden`, `allowed_actions`) and a replier's (`my_reply`), and both `trade` (a `services`
     * request) and `place_category` (a `places` request), of which a request has one at most.
     *
     * @urlParam serviceRequest string required The request's id. Example: 019ac6a0-11aa-7b22-8c33-4d55e66f7a01
     *
     * @response {"data": {"id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "area": "services", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "place_category": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c05", "name": "صيدليات"}, "body": "محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.", "budget": {"amount": "500.00", "currency": "EGP"}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}, "status": "open", "expires_at": "2026-12-15T09:00:00Z", "photos": [{"id": "019ac6a2-33cc-7d44-8e55-6f77a88b9c03", "thumb_url": "https://media.awezeh.com/019ac6a2-33cc-7d44-8e55-6f77a88b9c03/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac6a2-33cc-7d44-8e55-6f77a88b9c03/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "requester": {"id": "019ac3a0-77aa-7b11-8c22-3d44e55f6a01", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "mine": true, "created_at": "2026-12-08T09:00:00Z", "replies_count": 1, "views_count": 3, "closed_at": null, "hidden": false, "allowed_actions": ["close"], "replies": [{"id": "019ac6a1-22bb-7c33-8d44-5e66f77a8b02", "request_id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "body": "أقدر أجيلك خلال ساعة، والمعاينة مجانًا.", "offered_price": {"amount": "350.00", "currency": "EGP"}, "mine": false, "replier": {"id": "019ac3a0-88bb-7c22-8d33-4e55f66a7b02", "name": "الأسطى محمود", "avatar_url": null, "member_since": "2026-11-21", "has_confirmed_phone": true, "provider": {"id": "019ac3b0-55ee-7f66-8a77-1b88c99d0e03", "display_name": "الأسطى محمود للسباكة", "verified": true}, "place": {"id": "019ac3c0-66ff-7a77-8b88-2c99d00e1f04", "name": "ورشة محمود للسباكة"}}, "created_at": "2026-12-08T09:20:00Z", "updated_at": "2026-12-08T09:20:00Z"}], "my_reply": {"id": "019ac6a1-22bb-7c33-8d44-5e66f77a8b02", "request_id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "body": "أقدر أجيلك خلال ساعة، والمعاينة مجانًا.", "offered_price": {"amount": "350.00", "currency": "EGP"}, "mine": true, "hidden": false, "replier": {"id": "019ac3a0-88bb-7c22-8d33-4e55f66a7b02", "name": "الأسطى محمود", "avatar_url": null, "member_since": "2026-11-21", "has_confirmed_phone": true, "provider": {"id": "019ac3b0-55ee-7f66-8a77-1b88c99d0e03", "display_name": "الأسطى محمود للسباكة", "verified": true}, "place": {"id": "019ac3c0-66ff-7a77-8b88-2c99d00e1f04", "name": "ورشة محمود للسباكة"}}, "created_at": "2026-12-08T09:20:00Z", "updated_at": "2026-12-08T09:20:00Z"}}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ServiceRequest $serviceRequest, ShowRequest $showRequest): RequestResource
    {
        Gate::authorize('view', $serviceRequest);

        return new RequestResource($showRequest->handle($serviceRequest, $user));
    }
}
