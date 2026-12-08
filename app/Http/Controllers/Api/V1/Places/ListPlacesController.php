<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\ListPlaces;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Places\ListPlacesRequest;
use App\Http\Resources\V1\Places\PlaceResource;
use App\Http\Resources\V1\Search\SearchMeta;
use App\Http\Viewer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Places
 */
final class ListPlacesController extends Controller
{
    /**
     * Places
     *
     * Published restaurants, shops and pharmacies, 20 a page (cursor pagination: pass
     * `meta.next_cursor` as `cursor`). Each carries whether it is open at the moment and its next
     * change (`opening`) and the week's hours; a place whose hours nobody entered has `is_open: null`. The phone, the
     * WhatsApp number and the location are the business's own and are shown as they are. No sign-in
     * needed.
     *
     * @unauthenticated
     *
     * @response {"data": [{"id": "019ac3b0-22bb-7c33-9d44-0e55f66a7b8c", "is_favorite": false, "owner_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c79", "name": "صيدلية الشفاء", "description": "صيدلية ومستلزمات طبية، توصيل لكل مناطق المدينة.", "category": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "slug": "pharmacies", "name": "صيدليات", "icon": "pill", "parent": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c00", "slug": "health", "name": "صحة"}}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "address_note": "بجوار البنك الأهلي", "location": {"lat": 30.37051, "lng": 30.50853, "exact": true}, "distance_m": 1316, "phone": "+20482601234", "whatsapp": "+201012345678", "whatsapp_url": "https://wa.me/201012345678", "delivers": true, "logo": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}, "cover": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d90", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d90/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d90/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}, "photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d91", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d91/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d91/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "opening": {"is_open": true, "always_open": false, "open_until": "2026-12-04T21:00:00Z", "opens_at_next": null, "label": "يقفل 11:00 م"}, "hours": [{"weekday": 0, "opens_at": "09:00", "closes_at": "23:00"}], "has_offers": true, "claimable": false, "published_at": "2026-12-01T09:00:00Z"}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/places", "per_page": 20, "next_cursor": null, "prev_cursor": null, "search": {"term": "شقة", "hint": null}}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"lat": ["حقل خط العرض مطلوب في حال ما إذا كان الترتيب يساوي nearest."]}}
     */
    public function __invoke(ListPlacesRequest $request, ListPlaces $listPlaces): AnonymousResourceCollection
    {
        $filters = $request->toData();

        return PlaceResource::collection($listPlaces->handle($filters, CarbonImmutable::now(), Viewer::of($request)))->additional(SearchMeta::of($filters->search));
    }
}
