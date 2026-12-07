<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Support\BookingRelations;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Bookings\BookingResource;
use Illuminate\Support\Facades\Gate;

/**
 * @group Bookings
 */
final class ShowBookingController extends Controller
{
    /**
     * A booking
     *
     * For its two parties only: the booking, its `timeline` (every change of status and of
     * time, oldest first, each by a side of the booking: `resident`, `counterpart`, `platform`
     * or `system`) and `allowed_actions`, what the caller may do now. To anyone else it does
     * not exist.
     *
     * @urlParam booking string required The booking's id. Example: 019ad1c0-22bb-7c33-9d44-5e66f77a8b01
     *
     * @response {"data": {"id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "kind": "service_visit", "status": "confirmed", "scheduled_at": "2026-12-12T13:00:00Z", "role": "resident", "subject": {"type": "provider", "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "title": "الأسطى حسن للسباكة"}, "resident": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c21", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "counterpart": {"is_platform": false, "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c22", "name": "حسن محمود", "avatar_url": null, "member_since": "2026-11-02", "has_confirmed_phone": true}, "note": "تسريب في حوض المطبخ.", "estimated_price": {"amount": "350.00", "currency": "EGP"}, "is_urgent": false, "request_reply_id": null, "address": {"note": "عمارة 12، الدور التالت، شقة 5", "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}}, "address_hidden": false, "allowed_actions": ["cancel", "reschedule"], "created_at": "2026-12-08T09:00:00Z", "timeline": [{"kind": "status", "from_status": null, "to_status": "requested", "by": "resident", "note": null, "old_scheduled_at": null, "new_scheduled_at": null, "at": "2026-12-08T09:00:00Z"}, {"kind": "status", "from_status": "requested", "to_status": "confirmed", "by": "counterpart", "note": null, "old_scheduled_at": null, "new_scheduled_at": null, "at": "2026-12-08T09:20:00Z"}]}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(Booking $booking): BookingResource
    {
        Gate::authorize('view', $booking);

        return new BookingResource($booking->load(BookingRelations::WITH_TIMELINE));
    }
}
