<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domains\Requests\Actions\ListOpenRequests;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Requests\ListOpenRequestsRequest;
use App\Http\Resources\V1\Requests\RequestResource;
use App\Http\Resources\V1\Search\SearchMeta;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Requests
 */
final class ListOpenRequestsController extends Controller
{
    /**
     * Open requests
     *
     * The public feed: open `marketplace` and `other` requests, which are told to nobody, newest
     * first, 20 a page, for any signed-in resident to answer. Requests for craftsmen, places and
     * real estate are never here: they are shown only to the accounts they are matched to
     * (GET /requests/for-me).
     *
     * @response {"data": [{"id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "area": "marketplace", "trade": null, "place_category": null, "body": "عايز أشتري غسالة مستعملة حالتها كويسة.", "budget": {"amount": "500.00", "currency": "EGP"}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.371, "lng": 30.509, "exact": false}, "status": "open", "expires_at": "2026-12-15T09:00:00Z", "photos": [], "requester": {"name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "mine": false, "created_at": "2026-12-08T09:00:00Z", "my_reply": null}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/requests/open", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(ListOpenRequestsRequest $request, ListOpenRequests $listOpenRequests): AnonymousResourceCollection
    {
        $filters = $request->toData();

        return RequestResource::collection($listOpenRequests->handle($request->account(), $filters))->additional(SearchMeta::of($filters->search));
    }
}
