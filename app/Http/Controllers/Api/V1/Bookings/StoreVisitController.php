<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\BookVisit;
use App\Domains\Bookings\Support\BookingRelations;
use App\Domains\Services\Models\Provider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bookings\StoreVisitRequest;
use App\Http\Resources\V1\Bookings\BookingResource;

/**
 * @group Bookings
 */
final class StoreVisitController extends Controller
{
    /**
     * Book a craftsman's visit
     *
     * A resident books a published craftsman: when, where, what for. The craftsman answers
     * (`confirm` or `decline`) and reads where to come only once they confirm. Needs a confirmed
     * phone number; one booking not yet over per craftsman, 5 in all (settings). Nobody books
     * themselves, and a craftsman who blocked the resident (or the other way) is not there.
     *
     * @urlParam provider string required The craftsman's profile id. Example: 019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11
     *
     * @response 201 {"data": {"id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "kind": "service_visit", "status": "requested", "scheduled_at": "2026-12-12T13:00:00Z", "role": "resident", "subject": {"type": "provider", "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "title": "الأسطى حسن للسباكة"}, "resident": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c21", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "counterpart": {"is_platform": false, "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c22", "name": "حسن محمود", "avatar_url": null, "member_since": "2026-11-02", "has_confirmed_phone": true}, "note": "تسريب في حوض المطبخ.", "estimated_price": {"amount": "350.00", "currency": "EGP"}, "is_urgent": false, "request_reply_id": null, "address": {"note": "عمارة 12، الدور التالت، شقة 5", "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}}, "address_hidden": false, "allowed_actions": ["cancel", "reschedule"], "review": {"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "rating": 5}, "can_review": false, "created_at": "2026-12-08T09:00:00Z"}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول.", "code": "phone_required", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="action_not_allowed" {"message": "مينفعش تعمل كده دلوقتي. شوف الحاجات المسموحة.", "code": "action_not_allowed", "errors": {"allowed_actions": []}}
     * @response 409 scenario="already_booked" {"message": "عندك حجز لسه شغال هنا. تابعه من حجوزاتي.", "code": "already_booked", "errors": {}}
     * @response 422 scenario="too_many_open_bookings" {"message": "عندك أقصى عدد حجوزات شغالة. استنى حجز يخلص أو الغي واحد.", "code": "too_many_open_bookings", "errors": {"limit": 5}}
     * @response 422 scenario="bad_booking_time" {"message": "الميعاد ده بره مواعيد الحجز. اختار ساعة تانية.", "code": "bad_booking_time", "errors": {"reason": "outside_hours", "from_hour": 9, "to_hour": 21, "ahead_days": 30, "timezone": "Africa/Cairo"}}
     * @response 422 scenario="validation_failed" {"message": "راجع البيانات اللي دخلتها.", "code": "validation_failed", "errors": {"scheduled_at": ["الميعاد مطلوب."]}}
     */
    public function __invoke(StoreVisitRequest $request, BookVisit $bookVisit): BookingResource
    {
        // A model created in this request answers 201 by itself.
        return new BookingResource($bookVisit->handle($request->account(), $request->content(Provider::class), $request->toData())->load(BookingRelations::SHOWN));
    }
}
