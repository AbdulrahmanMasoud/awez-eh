<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Domains\Identity\Models\User;
use App\Domains\Reviews\Actions\ListProviderReviews;
use App\Domains\Services\Models\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Reviews\ReviewResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * @group Reviews
 */
final class ListProviderReviewsController extends Controller
{
    /**
     * A craftsman's reviews
     *
     * Newest first, 20 a page, without the reviews a moderator hid. The reviewer is a first name
     * and an initial. No sign-in needed.
     *
     * @unauthenticated
     *
     * @urlParam provider string required The craftsman's id. Example: 019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "provider_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "rating": 5, "comment": "شغل نضيف وفي الميعاد.", "reviewer": {"name": "منى إ."}, "reply": {"body": "شكرًا لحضرتك.", "at": "2026-12-11T12:00:00Z"}, "edited": false, "created_at": "2026-12-11T10:00:00Z", "is_hidden": false, "can_edit": false, "can_reply": false}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/providers/019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11/reviews", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(Request $request, Provider $provider, ListProviderReviews $listProviderReviews): AnonymousResourceCollection
    {
        $viewer = $request->user('sanctum');

        Gate::forUser($viewer instanceof User ? $viewer : null)->authorize('view', $provider);

        return ReviewResource::collection($listProviderReviews->handle($provider));
    }
}
