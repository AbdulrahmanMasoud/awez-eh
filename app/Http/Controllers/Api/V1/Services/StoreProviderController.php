<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Services;

use App\Domains\Services\Actions\CreateProvider;
use App\Domains\Services\Support\ProviderRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Services\StoreProviderRequest;
use App\Http\Resources\V1\Services\OwnProviderResource;

/**
 * @group Craftsmen
 */
final class StoreProviderController extends Controller
{
    /**
     * Become a craftsman
     *
     * Creates the account's craftsman profile, one per account, with its trades, price list, picture
     * and work photos (their uploads), as a draft, or sent to review with `submit: true`. It is
     * public only once a moderator approves it. Needs a confirmed phone number.
     *
     * @response 201 {"data": {"id": "019ac3a0-11aa-7b22-8c33-9d44e55f6a7b", "is_favorite": false, "user_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c78", "display_name": "الأسطى محمود السباك", "bio": "تركيب وصيانة الأدوات الصحية وكشف التسريبات. خبرة 12 سنة.", "trades": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "slug": "plumber", "name": "سباك", "icon": "wrench", "is_primary": true}], "prices": [{"id": "019ac3a0-11ab-7001-9a10-1b2c3d4e5f60", "label": "المعاينة", "price_from": {"amount": "100.00", "currency": "EGP"}, "price_to": null, "unit": "visit"}, {"id": "019ac3a0-11ab-7002-9a10-1b2c3d4e5f61", "label": "تغيير خلاط", "price_from": {"amount": "150.00", "currency": "EGP"}, "price_to": {"amount": "250.00", "currency": "EGP"}, "unit": "job"}], "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.37051, "lng": 30.50853, "exact": true}, "service_radius_km": 10, "years_experience": 12, "is_available": false, "verified": false, "rating": {"average": "4.6", "count": 23}, "jobs_done": 41, "badges": ["verified", "top_rated"], "avatar": {"id": "019ac3a0-11ab-7003-9a10-1b2c3d4e5f62", "thumb_url": "https://media.awezeh.com/019ac3a0-11ab-7003-9a10-1b2c3d4e5f62/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac3a0-11ab-7003-9a10-1b2c3d4e5f62/conversions/photo-large.webp", "width": 800, "height": 800, "processing": false}, "work_photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 2560, "height": 1920, "processing": false}], "member_since": "2026-11-20", "published_at": null, "status": "pending_review", "rejection_reason": null, "changed_since_review": false, "editable": true, "allowed_actions": ["archive"], "created_at": "2026-12-04T09:00:00Z", "availability": {"available": false, "until": null}, "verification": {"status": "unverified", "rejection_reason": null, "requested_at": null, "decided_at": null}}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول عشان الناس تقدر توصلك.", "code": "phone_required", "errors": {}}
     * @response 409 scenario="provider_exists" {"message": "عندك ملف صنايعي بالفعل.", "code": "provider_exists", "errors": {"status": "published"}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"primary_trade_id": ["حقل الحرفة الأساسية غير موجود في الحرف."]}}
     * @response 422 scenario="upload_not_available" {"message": "صورة من الصور مش موجودة أو انتهت مدتها. ارفعها تاني.", "code": "upload_not_available", "errors": {}}
     * @response 422 scenario="too_many_files" {"message": "وصلت لأقصى عدد صور هنا.", "code": "too_many_files", "errors": {"limit": 12}}
     */
    public function __invoke(StoreProviderRequest $request, CreateProvider $createProvider): OwnProviderResource
    {
        // A model created in this request answers 201 by itself.
        return new OwnProviderResource($createProvider->handle($request->account(), $request->toData())->load(ProviderRelations::SHOWN));
    }
}
