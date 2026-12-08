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
     * @response {"data": [{"id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "area": "services", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "place_category": null, "body": "محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.", "budget": {"amount": "500.00", "currency": "EGP"}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.371, "lng": 30.509, "exact": false}, "status": "open", "expires_at": "2026-12-15T09:00:00Z", "photos": [], "requester": {"name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "mine": false, "created_at": "2026-12-08T09:00:00Z", "my_reply": null, "matched_at": "2026-12-08T09:00:02Z", "new": true}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/requests/for-me", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListRequestsForMe $listRequestsForMe): AnonymousResourceCollection
    {
        return RequestResource::collection($listRequestsForMe->handle($user));
    }
}
