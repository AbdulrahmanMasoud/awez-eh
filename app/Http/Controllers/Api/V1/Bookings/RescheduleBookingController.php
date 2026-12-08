<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\RescheduleBooking;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Support\BookingParties;
use App\Domains\Bookings\Support\BookingRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bookings\RescheduleBookingRequest;
use App\Http\Resources\V1\Bookings\BookingResource;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * @group Bookings
 */
final class RescheduleBookingController extends Controller
{
    /**
     * Give a booking a new time
     *
     * Either party, while the booking is `requested` or `confirmed`, with a reason the other
     * reads. When the resident moves a confirmed booking it goes back to `requested`: the other
     * side accepts the new time (`confirm`) or declines. When the owner or the craftsman moves
     * it, it stays as it is and the resident may cancel. The timeline keeps the old and the new
     * time.
     *
     * @urlParam booking string required The booking's id. Example: 019ad1c0-22bb-7c33-9d44-5e66f77a8b01
     *
     * @response {"data": {"id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "kind": "service_visit", "status": "requested", "scheduled_at": "2026-12-12T13:00:00Z", "role": "resident", "subject": {"type": "provider", "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "title": "الأسطى حسن للسباكة"}, "resident": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c21", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "counterpart": {"is_platform": false, "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c22", "name": "حسن محمود", "avatar_url": null, "member_since": "2026-11-02", "has_confirmed_phone": true}, "note": "تسريب في حوض المطبخ.", "estimated_price": {"amount": "350.00", "currency": "EGP"}, "is_urgent": false, "request_reply_id": null, "address": {"note": "عمارة 12، الدور التالت، شقة 5", "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}}, "address_hidden": false, "allowed_actions": ["cancel", "reschedule"], "review": {"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "rating": 5}, "can_review": false, "created_at": "2026-12-08T09:00:00Z", "timeline": [{"kind": "rescheduled", "from_status": "confirmed", "to_status": "requested", "by": "resident", "note": "عندي شغل في الميعاد ده.", "old_scheduled_at": "2026-12-11T13:00:00Z", "new_scheduled_at": "2026-12-12T13:00:00Z", "at": "2026-12-08T10:00:00Z"}]}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="booking_move_not_allowed" {"message": "الحجز مش في حالة تسمح بكده دلوقتي.", "code": "booking_move_not_allowed", "errors": {}}
     * @response 422 scenario="bad_booking_time" {"message": "الميعاد ده بره مواعيد الحجز. اختار ساعة تانية.", "code": "bad_booking_time", "errors": {"reason": "outside_hours", "from_hour": 9, "to_hour": 21, "ahead_days": 30, "timezone": "Africa/Cairo"}}
     * @response 422 scenario="validation_failed" {"message": "راجع البيانات اللي دخلتها.", "code": "validation_failed", "errors": {"scheduled_at": ["الميعاد مطلوب."]}}
     */
    public function __invoke(RescheduleBookingRequest $request, Booking $booking, RescheduleBooking $rescheduleBooking): BookingResource
    {
        $account = $request->account();
        // The policy let a party through; anyone else never gets here.
        $role = BookingParties::roleOf($booking, $account) ?? throw new ModelNotFoundException()->setModel(Booking::class, [$booking->id]);

        return new BookingResource($rescheduleBooking->handle($booking, $role, $account, $request->time(), $request->reason())->load(BookingRelations::WITH_TIMELINE));
    }
}
