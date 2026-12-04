<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\CreatePlace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Places\StorePlaceRequest;
use App\Http\Resources\V1\Places\OwnPlaceResource;

/**
 * @group Places
 */
final class StorePlaceController extends Controller
{
    /**
     * Add a place
     *
     * Creates the resident's own place with its logo, cover and photos (their uploads) and its
     * week of hours, as a draft, or sent to review with `submit: true`. It is public only once a
     * moderator approves it. Needs a confirmed phone number.
     *
     * @response 201 {"data": {"id": "019ac3b0-22bb-7c33-9d44-0e55f66a7b8c", "name": "صيدلية الشفاء", "description": "صيدلية ومستلزمات طبية، توصيل لكل مناطق المدينة.", "category": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "slug": "pharmacies", "name": "صيدليات", "icon": "pill", "parent": null}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "address_note": "بجوار البنك الأهلي", "location": {"lat": 30.37051, "lng": 30.50853, "exact": true}, "phone": "+20482601234", "whatsapp": "+201012345678", "whatsapp_url": "https://wa.me/201012345678", "delivers": true, "logo": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}, "cover": null, "photos": [], "opening": {"is_open": null, "always_open": false, "open_until": null, "opens_at_next": null, "label": null}, "hours": [], "has_offers": false, "claimable": false, "published_at": null, "status": "pending_review", "rejection_reason": null, "changed_since_review": false, "editable": true, "allowed_actions": ["archive"], "created_at": "2026-12-04T09:00:00Z"}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول عشان الناس تقدر توصلك.", "code": "phone_required", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"whatsapp": ["اكتب رقم موبايل مصري صحيح للواتساب."]}}
     * @response 422 scenario="opening_hours_overlap" {"message": "فيه فترتين في المواعيد داخلين في بعض. راجع المواعيد.", "code": "opening_hours_overlap", "errors": {}}
     * @response 422 scenario="upload_not_available" {"message": "صورة من الصور مش موجودة أو انتهت مدتها. ارفعها تاني.", "code": "upload_not_available", "errors": {}}
     */
    public function __invoke(StorePlaceRequest $request, CreatePlace $createPlace): OwnPlaceResource
    {
        // A model created in this request answers 201 by itself.
        return new OwnPlaceResource($createPlace->handle($request->account(), $request->toData()));
    }
}
