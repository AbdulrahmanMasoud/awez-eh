<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\AcceptUrgentOffer;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Support\BookingRelations;
use App\Domains\Services\Models\Provider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bookings\UrgentRequestRequest;
use App\Http\Resources\V1\Bookings\BookingResource;

final class AcceptUrgentOfferController extends Controller
{
    /**
     * Choose a craftsman's offer
     *
     * The resident accepts one offer. The craftsman becomes the booking's other side, the booking
     * is `confirmed` for the time they said they would arrive, at their price, and the other
     * craftsmen asked are told it is taken. From here it is an ordinary visit: the answer is the
     * booking, and its moves (`on-the-way`, `start`, `complete`, the review) are the usual ones.
     *
     * @urlParam booking string required The urgent request's id. Example: 019ad1c0-22bb-7c33-9d44-5e66f77a8b01
     * @urlParam provider string required The profile id of the craftsman whose offer is chosen. Example: 019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11
     *
     * @response {"data": {"id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "kind": "service_visit", "status": "confirmed", "scheduled_at": "2026-12-13T20:27:00Z", "role": "resident", "subject": {"type": "provider", "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "title": "الأسطى حسن للسباكة"}, "resident": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c21", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "counterpart": {"is_platform": false, "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c22", "name": "حسن محمود", "avatar_url": null, "member_since": "2026-11-02", "has_confirmed_phone": true}, "note": "ماسورة المطبخ اتكسرت والمية مغرقة الأرض.", "estimated_price": {"amount": "300.00", "currency": "EGP"}, "is_urgent": true, "request_reply_id": null, "address": {"note": "عمارة 12، الدور التالت، شقة 5", "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}}, "address_hidden": false, "allowed_actions": ["cancel", "reschedule"], "review": {"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "rating": 5}, "can_review": false, "created_at": "2026-12-13T20:00:00Z", "timeline": [{"kind": "status", "from_status": null, "to_status": "requested", "by": "resident", "note": null, "old_scheduled_at": null, "new_scheduled_at": null, "at": "2026-12-13T20:00:00Z"}, {"kind": "status", "from_status": "requested", "to_status": "confirmed", "by": "counterpart", "note": null, "old_scheduled_at": null, "new_scheduled_at": null, "at": "2026-12-13T20:05:00Z"}]}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="urgent_closed" {"message": "الطلب المستعجل ده اتقفل.", "code": "urgent_closed", "errors": {}}
     */
    public function __invoke(UrgentRequestRequest $request, Booking $booking, Provider $provider, AcceptUrgentOffer $acceptUrgentOffer): BookingResource
    {
        return new BookingResource($acceptUrgentOffer->handle($request->account(), $booking, $provider)->load(BookingRelations::WITH_TIMELINE));
    }
}
