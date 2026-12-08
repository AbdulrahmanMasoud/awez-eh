<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Actions\ListRequestsForMe;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Requests\RequestResource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Requests
 */
final class ListRequestsForMeController extends Controller
{
    /**
     * Requests for me
     *
     * The open requests this account was matched to (as a craftsman, the owner of a place or of
     * a property), newest first, 20 a page. `new` is true the first time a request is read here;
     * reading it marks it seen and counts one view. `my_reply` is the account's own reply, if any.
     * An account matched to nothing gets an empty list.
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "area": "services", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "place_category": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c05", "name": "صيدليات"}, "body": "محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.", "budget": {"amount": "500.00", "currency": "EGP"}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.371, "lng": 30.509, "exact": false}, "status": "open", "expires_at": "2026-12-15T09:00:00Z", "photos": [{"id": "019ac6a2-33cc-7d44-8e55-6f77a88b9c03", "thumb_url": "https://media.awezeh.com/019ac6a2-33cc-7d44-8e55-6f77a88b9c03/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac6a2-33cc-7d44-8e55-6f77a88b9c03/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "requester": {"id": "019ac3a0-77aa-7b11-8c22-3d44e55f6a01", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "mine": false, "created_at": "2026-12-08T09:00:00Z", "my_reply": {"id": "019ac6a1-22bb-7c33-8d44-5e66f77a8b02", "request_id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "body": "أقدر أجيلك خلال ساعة، والمعاينة مجانًا.", "offered_price": {"amount": "350.00", "currency": "EGP"}, "mine": true, "hidden": false, "replier": {"id": "019ac3a0-88bb-7c22-8d33-4e55f66a7b02", "name": "الأسطى محمود", "avatar_url": null, "member_since": "2026-11-21", "has_confirmed_phone": true, "provider": {"id": "019ac3b0-55ee-7f66-8a77-1b88c99d0e03", "display_name": "الأسطى محمود للسباكة", "verified": true}, "place": {"id": "019ac3c0-66ff-7a77-8b88-2c99d00e1f04", "name": "ورشة محمود للسباكة"}}, "created_at": "2026-12-08T09:20:00Z", "updated_at": "2026-12-08T09:20:00Z"}, "matched_at": "2026-12-08T09:00:02Z", "new": true}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/requests/for-me", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListRequestsForMe $listRequestsForMe): AnonymousResourceCollection
    {
        return RequestResource::collection($listRequestsForMe->handle($user));
    }
}
