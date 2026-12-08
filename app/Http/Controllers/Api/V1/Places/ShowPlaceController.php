<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Identity\Models\User;
use App\Domains\Places\Actions\ShowPlace;
use App\Domains\Places\Models\Place;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Places\PlaceResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * @group Places
 */
final class ShowPlaceController extends Controller
{
    /**
     * A place
     *
     * A published place, or one of the signed-in resident's own in any status, with its items
     * grouped under their headings in the owner's order and the offers running now. Anything else
     * is not found.
     *
     * @unauthenticated
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response {"data": {"id": "019ac3b0-22bb-7c33-9d44-0e55f66a7b8c", "is_favorite": false, "owner_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c79", "name": "صيدلية الشفاء", "description": "صيدلية ومستلزمات طبية، توصيل لكل مناطق المدينة.", "category": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "slug": "pharmacies", "name": "صيدليات", "icon": "pill", "parent": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c00", "slug": "health", "name": "صحة"}}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "address_note": "بجوار البنك الأهلي", "location": {"lat": 30.37051, "lng": 30.50853, "exact": true}, "phone": "+20482601234", "whatsapp": "+201012345678", "whatsapp_url": "https://wa.me/201012345678", "delivers": true, "logo": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}, "cover": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d90", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d90/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d90/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}, "photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d91", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d91/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d91/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "opening": {"is_open": true, "always_open": false, "open_until": "2026-12-04T21:00:00Z", "opens_at_next": null, "label": "يقفل 11:00 م"}, "hours": [{"weekday": 0, "opens_at": "09:00", "closes_at": "23:00"}], "has_offers": true, "claimable": false, "published_at": "2026-12-01T09:00:00Z", "items": [{"section": "خدمات", "items": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c04", "name": "قياس الضغط", "description": null, "section": "خدمات", "price": {"amount": "20.00", "currency": "EGP"}, "is_available": true, "photo": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d92", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d92/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d92/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}}]}], "offers": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c06", "title": "خصم ١٠٪ على مستحضرات التجميل", "description": null, "starts_at": "2026-12-01T22:00:00Z", "ends_at": "2026-12-20T22:00:00Z", "photo": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d93", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d93/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d93/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}}]}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(Request $request, Place $place, ShowPlace $showPlace): PlaceResource
    {
        $viewer = $request->user('sanctum');
        $viewer = $viewer instanceof User ? $viewer : null;
        Gate::forUser($viewer)->authorize('view', $place);

        return new PlaceResource($showPlace->handle($place, CarbonImmutable::now()));
    }
}
