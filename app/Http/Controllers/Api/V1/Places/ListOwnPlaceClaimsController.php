<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Actions\ListOwnPlaceClaims;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Places\PlaceClaimResource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Places
 */
final class ListOwnPlaceClaimsController extends Controller
{
    /**
     * My claims
     *
     * The resident's own claims of places, newest first, 20 a page, each with where it stands
     * (`pending`, `approved`, `rejected`) and why it was refused.
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"id": "019ac3c1-33cc-7d44-8e55-1f66a77b8c9d", "place": {"id": "019ac3b0-22bb-7c33-9d44-0e55f66a7b8c", "name": "صيدلية الشفاء"}, "note": "أنا صاحب الصيدلية ومعايا السجل التجاري.", "status": "pending", "rejection_reason": null, "created_at": "2026-12-04T09:00:00Z", "decided_at": null}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/place-claims", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListOwnPlaceClaims $listOwnPlaceClaims): AnonymousResourceCollection
    {
        return PlaceClaimResource::collection($listOwnPlaceClaims->handle($user));
    }
}
