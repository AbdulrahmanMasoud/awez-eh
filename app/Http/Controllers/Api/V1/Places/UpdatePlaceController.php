<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\UpdatePlace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Places\UpdatePlaceRequest;
use App\Http\Resources\V1\Places\OwnPlaceResource;

/**
 * @group Places
 */
final class UpdatePlaceController extends Controller
{
    /**
     * Edit a place
     *
     * Changes only the fields sent. Changing only the phone, the WhatsApp number or `delivers`, or
     * removing or reordering photos, keeps a published place public; the name, the category, the
     * description, the district, the address, the pin, or a new logo, cover or photo send it back to
     * review and hide it until approved. Hours, items and offers have their own endpoints and are
     * never reviewed. An archived place is not edited.
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response {"data": {"id": "019ac3b0-22bb-7c33-9d44-0e55f66a7b8c", "name": "صيدلية الشفاء", "description": "صيدلية ومستلزمات طبية، توصيل لكل مناطق المدينة.", "category": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "slug": "pharmacies", "name": "صيدليات", "icon": "pill", "parent": null}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "الحي الثاني"}, "address_note": "بجوار البنك الأهلي", "location": {"lat": 30.37051, "lng": 30.50853, "exact": true}, "phone": "+20482601234", "whatsapp": "+201012345678", "whatsapp_url": "https://wa.me/201012345678", "delivers": true, "logo": {"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}, "cover": null, "photos": [], "opening": {"is_open": null, "always_open": false, "open_until": null, "opens_at_next": null, "label": null}, "hours": [], "has_offers": false, "claimable": false, "published_at": null, "status": "pending_review", "rejection_reason": null, "changed_since_review": false, "editable": true, "allowed_actions": ["archive"], "created_at": "2026-12-04T09:00:00Z"}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="not_editable" {"message": "الإعلان ده اتقفل (اتباع أو اتأجر أو اتأرشف) ومينفعش يتعدّل.", "code": "not_editable", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"name": ["حقل الاسم مطلوب."]}}
     */
    public function __invoke(UpdatePlaceRequest $request, UpdatePlace $updatePlace): OwnPlaceResource
    {
        return new OwnPlaceResource($updatePlace->handle($request->place(), $request->account(), $request->toData()));
    }
}
