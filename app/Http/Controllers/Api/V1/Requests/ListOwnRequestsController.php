<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domains\Identity\Models\User;
use App\Domains\Requests\Actions\ListOwnRequests;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Requests\RequestResource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Requests
 */
final class ListOwnRequestsController extends Controller
{
    /**
     * My requests
     *
     * The resident's own requests in every status, newest first, 20 a page, each with how many
     * replies and views it has and what they may do next (`allowed_actions`: `close`). The
     * replies themselves are on the request's page (GET /requests/{id}).
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "area": "services", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "place_category": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c05", "name": "صيدليات"}, "body": "محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.", "budget": {"amount": "500.00", "currency": "EGP"}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}, "status": "open", "expires_at": "2026-12-15T09:00:00Z", "photos": [{"id": "019ac6a2-33cc-7d44-8e55-6f77a88b9c03", "thumb_url": "https://media.awezeh.com/019ac6a2-33cc-7d44-8e55-6f77a88b9c03/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac6a2-33cc-7d44-8e55-6f77a88b9c03/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "requester": {"id": "019ac3a0-77aa-7b11-8c22-3d44e55f6a01", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "mine": true, "created_at": "2026-12-08T09:00:00Z", "replies_count": 1, "views_count": 3, "closed_at": null, "hidden": false, "allowed_actions": ["close"]}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/requests", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListOwnRequests $listOwnRequests): AnonymousResourceCollection
    {
        return RequestResource::collection($listOwnRequests->handle($user));
    }
}
