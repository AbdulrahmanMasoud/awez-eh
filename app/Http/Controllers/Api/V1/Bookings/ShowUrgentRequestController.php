<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Support\UrgentRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bookings\UrgentRequestRequest;
use App\Http\Resources\V1\Bookings\UrgentRequestResource;

final class ShowUrgentRequestController extends Controller
{
    /**
     * Follow an urgent request
     *
     * For the resident who made it: where it stands (`stage`: `searching`, `choosing` once an
     * offer is in, `accepted`, `unanswered` when nobody took it, `cancelled`), the round, and the
     * offers so far, the soonest to arrive first. Of a craftsman it shows their public profile's
     * rating and badges and how far they are, to the nearest 100 m. Poll it while `searching` or
     * `choosing`; a push says when an offer arrives.
     *
     * @urlParam booking string required The urgent request's id. Example: 019ad1c0-22bb-7c33-9d44-5e66f77a8b01
     *
     * @response {"data": {"id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "stage": "choosing", "status": "requested", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "note": "ماسورة المطبخ اتكسرت والمية مغرقة الأرض.", "address": {"note": "عمارة 12، الدور التالت، شقة 5", "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}}, "photos": [], "round": 1, "max_rounds": 3, "asked": 3, "offers": [{"provider": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "display_name": "الأسطى حسن للسباكة", "avatar": null, "verified": true, "rating": {"average": "4.7", "count": 31}, "jobs_done": 58, "badges": ["verified", "quick_reply"]}, "eta_minutes": 25, "price": {"amount": "300.00", "currency": "EGP"}, "distance_m": 1200, "offered_at": "2026-12-13T20:01:10Z"}], "accepted_provider_id": null, "expires_at": "2026-12-13T20:30:00Z", "allowed_actions": ["cancel"], "created_at": "2026-12-13T20:00:00Z"}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(UrgentRequestRequest $request, Booking $booking): UrgentRequestResource
    {
        return new UrgentRequestResource($booking->load(UrgentRelations::REQUEST));
    }
}
