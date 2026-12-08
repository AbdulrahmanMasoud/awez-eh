<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Actions\ListRepliedRequests;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Requests\RequestResource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Requests
 */
final class ListRepliedRequestsController extends Controller
{
    /**
     * Requests I replied to
     *
     * The requests this account replied to, in every status (`open`, `closed`, `expired`), newest
     * request first, 20 a page. `my_reply` is the account's own reply; other accounts' replies
     * are never here.
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "area": "marketplace", "trade": null, "place_category": null, "body": "عايز أشتري غسالة مستعملة حالتها كويسة.", "budget": {"amount": "500.00", "currency": "EGP"}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.371, "lng": 30.509, "exact": false}, "status": "closed", "expires_at": "2026-12-15T09:00:00Z", "photos": [], "requester": {"name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "mine": false, "created_at": "2026-12-08T09:00:00Z", "my_reply": {"id": "019ac6a0-22bb-7c33-9d44-5e66f77a8b02", "body": "عندي غسالة حالتها ممتازة.", "offered_price": {"amount": "450.00", "currency": "EGP"}, "mine": true, "created_at": "2026-12-08T10:00:00Z"}}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/request-replies", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListRepliedRequests $listRepliedRequests): AnonymousResourceCollection
    {
        return RequestResource::collection($listRepliedRequests->handle($user));
    }
}
