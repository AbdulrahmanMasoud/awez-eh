<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\RequestUrgentVisit;
use App\Domains\Bookings\Support\UrgentRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bookings\StoreUrgentRequest;
use App\Http\Resources\V1\Bookings\UrgentRequestResource;

final class StoreUrgentRequestController extends Controller
{
    /**
     * Ask for a craftsman now
     *
     * "A craftsman in 30 minutes": the resident names the trade and where to come. The nearest 3
     * available craftsmen of the trade are asked at once, each with 3 minutes to offer (when they
     * would arrive, and a price) or say no; with no offer the next 3 are asked, up to 3 rounds
     * (settings). Follow it with GET /urgent/{booking}, choose with
     * POST /urgent/{booking}/accept/{provider}, withdraw it with POST /bookings/{booking}/cancel.
     * If nobody offers, the request is closed and the resident is told. Needs a confirmed phone
     * number; one urgent request at a time, 3 a day (settings).
     *
     * @response 201 {"data": {"id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "stage": "searching", "status": "requested", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "note": "ماسورة المطبخ اتكسرت والمية مغرقة الأرض.", "address": {"note": "عمارة 12، الدور التالت، شقة 5", "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}}, "photos": [{"id": "019ad1c1-33cc-7d44-8e55-6f77a88b9c04", "thumb_url": "https://media.awezeh.com/019ad1c1-33cc-7d44-8e55-6f77a88b9c04/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ad1c1-33cc-7d44-8e55-6f77a88b9c04/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "round": 0, "max_rounds": 3, "asked": 0, "offers": [{"provider": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "display_name": "الأسطى حسن للسباكة", "avatar": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c41", "thumb_url": "https://media.awezeh.com/019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c41/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c41/conversions/photo-large.webp", "width": 800, "height": 800, "processing": false}, "verified": true, "rating": {"average": "4.7", "count": 31}, "jobs_done": 58, "badges": ["verified", "quick_reply"]}, "eta_minutes": 25, "price": {"amount": "300.00", "currency": "EGP"}, "distance_m": 1200, "offered_at": "2026-12-13T20:01:10Z"}], "accepted_provider_id": null, "expires_at": "2026-12-13T20:30:00Z", "allowed_actions": ["cancel"], "created_at": "2026-12-13T20:00:00Z"}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول.", "code": "phone_required", "errors": {}}
     * @response 409 scenario="urgent_already_open" {"message": "عندك طلب مستعجل شغال دلوقتي. تابعه أو الغيه الأول.", "code": "urgent_already_open", "errors": {}}
     * @response 422 scenario="too_many_urgent_requests" {"message": "طلبت أقصى عدد طلبات مستعجلة النهارده.", "code": "too_many_urgent_requests", "errors": {"limit": 3}}
     * @response 422 scenario="validation_failed" {"message": "راجع البيانات اللي دخلتها.", "code": "validation_failed", "errors": {"lat": ["خط العرض مطلوب."]}}
     * @response 422 scenario="upload_not_available" {"message": "صورة من الصور مش موجودة أو انتهت مدتها. ارفعها تاني.", "code": "upload_not_available", "errors": {}}
     */
    public function __invoke(StoreUrgentRequest $request, RequestUrgentVisit $requestUrgentVisit): UrgentRequestResource
    {
        // A model created in this request answers 201 by itself.
        return new UrgentRequestResource($requestUrgentVisit->handle($request->account(), $request->toData())->load(UrgentRelations::REQUEST));
    }
}
