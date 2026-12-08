<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Actions\ListOwnPlaces;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Places\OwnPlaceResource;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Places
 */
final class ListOwnPlacesController extends Controller
{
    /**
     * My places
     *
     * The resident's own places in every status, newest first, 20 a page, each with why it was
     * rejected and what they may do next (`allowed_actions`: `submit`, `pause`, `resume`, `archive`).
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"id": "019ac3b0-22bb-7c33-9d44-0e55f66a7b8c", "name": "صيدلية الشفاء", "description": "صيدلية ومستلزمات طبية، توصيل لكل مناطق المدينة.", "category": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "slug": "pharmacies", "name": "صيدليات", "icon": "pill", "parent": null}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "address_note": "بجوار البنك الأهلي", "location": {"lat": 30.37051, "lng": 30.50853, "exact": true}, "phone": "+20482601234", "whatsapp": "+201012345678", "whatsapp_url": "https://wa.me/201012345678", "delivers": true, "logo": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}, "cover": null, "photos": [], "opening": {"is_open": null, "always_open": false, "open_until": null, "opens_at_next": null, "label": null}, "hours": [], "has_offers": false, "claimable": false, "published_at": null, "status": "pending_review", "rejection_reason": null, "changed_since_review": false, "editable": true, "allowed_actions": ["archive"], "created_at": "2026-12-04T09:00:00Z"}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/places", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListOwnPlaces $listOwnPlaces): AnonymousResourceCollection
    {
        return OwnPlaceResource::collection($listOwnPlaces->handle($user, CarbonImmutable::now()));
    }
}
