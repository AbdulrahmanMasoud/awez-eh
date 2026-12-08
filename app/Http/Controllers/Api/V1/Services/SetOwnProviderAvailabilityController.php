<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Services;

use App\Domains\Services\Actions\SetProviderAvailability;
use App\Domains\Services\Actions\ShowProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Services\SetAvailabilityRequest;
use App\Http\Resources\V1\Services\OwnProviderResource;

final class SetOwnProviderAvailabilityController extends Controller
{
    /**
     * Craftsman mode: available now
     *
     * A craftsman says they take urgent jobs now, and where they are: the nearest available
     * craftsmen are the ones asked about an urgent request. For a published profile whose account
     * has a confirmed number, and verified (a setting). It turns itself off 8 hours later
     * (`availability.until`, a setting) unless sent again, which also moves the pin. `false`
     * stops it: requests still waiting for this craftsman's answer count as declined, and where
     * they were is forgotten.
     *
     * @response {"data": {"id": "019ac3a0-11aa-7b22-8c33-9d44e55f6a7b", "is_favorite": false, "user_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c78", "display_name": "الأسطى محمود السباك", "bio": "تركيب وصيانة الأدوات الصحية وكشف التسريبات. خبرة 12 سنة.", "trades": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "slug": "plumber", "name": "سباك", "icon": "wrench", "is_primary": true}], "prices": [{"id": "019ac3a0-11ab-7001-9a10-1b2c3d4e5f60", "label": "المعاينة", "price_from": {"amount": "100.00", "currency": "EGP"}, "price_to": null, "unit": "visit"}, {"id": "019ac3a0-11ab-7002-9a10-1b2c3d4e5f61", "label": "تغيير خلاط", "price_from": {"amount": "150.00", "currency": "EGP"}, "price_to": {"amount": "250.00", "currency": "EGP"}, "unit": "job"}], "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.37051, "lng": 30.50853, "exact": true}, "service_radius_km": 10, "years_experience": 12, "is_available": true, "verified": true, "rating": {"average": "4.6", "count": 23}, "jobs_done": 41, "badges": ["verified", "top_rated"], "avatar": {"id": "019ac3a0-11ab-7003-9a10-1b2c3d4e5f62", "thumb_url": "https://media.awezeh.com/019ac3a0-11ab-7003-9a10-1b2c3d4e5f62/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac3a0-11ab-7003-9a10-1b2c3d4e5f62/conversions/photo-large.webp", "width": 800, "height": 800, "processing": false}, "work_photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 2560, "height": 1920, "processing": false}], "member_since": "2026-11-20", "published_at": "2026-12-05T10:00:00Z", "status": "published", "rejection_reason": null, "changed_since_review": false, "editable": true, "allowed_actions": ["pause", "archive"], "created_at": "2026-12-04T09:00:00Z", "availability": {"available": true, "until": "2026-12-14T04:00:00Z"}, "verification": {"status": "verified", "rejection_reason": null, "requested_at": null, "decided_at": null}}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول.", "code": "phone_required", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="cannot_be_available" {"message": "الملف لازم يكون موثّق عشان تستقبل طلبات مستعجلة.", "code": "cannot_be_available", "errors": {"reason": "not_verified"}}
     * @response 422 scenario="validation_failed" {"message": "راجع البيانات اللي دخلتها.", "code": "validation_failed", "errors": {"lat": ["خط العرض مطلوب."]}}
     */
    public function __invoke(SetAvailabilityRequest $request, SetProviderAvailability $setProviderAvailability, ShowProvider $showProvider): OwnProviderResource
    {
        $provider = $setProviderAvailability->handle($request->provider(), $request->account(), $request->available(), $request->pin());

        return new OwnProviderResource($showProvider->handle($provider));
    }
}
