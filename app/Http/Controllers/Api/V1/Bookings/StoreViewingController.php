<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\BookViewing;
use App\Domains\Bookings\Support\BookingRelations;
use App\Domains\RealEstate\Models\Property;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bookings\StoreViewingRequest;
use App\Http\Resources\V1\Bookings\BookingResource;

/**
 * @group Bookings
 */
final class StoreViewingController extends Controller
{
    /**
     * Book a viewing
     *
     * A resident asks to see a published property at a time. Its owner answers in the app
     * (`confirm` or `decline`); for a property the platform brokers the platform's team answers,
     * and `counterpart` is the platform: the owner is never named. Needs a confirmed phone
     * number; one booking not yet over per property, 5 in all (settings). Nobody books their own
     * property, and a property whose owner blocked the resident (or the other way) is not there.
     *
     * The example is a viewing of an owner's property and shows every field a booking can carry,
     * objects as objects: a viewing's `estimated_price` and `review` are null, and it has no
     * `address`. Of a brokered property, `counterpart` is the platform: `is_platform` true, no
     * `id`, `member_since` null.
     *
     * @urlParam property string required The property's id. Example: 019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c31
     *
     * @response 201 {"data": {"id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b02", "kind": "property_viewing", "status": "requested", "scheduled_at": "2026-12-12T13:00:00Z", "role": "resident", "subject": {"type": "property", "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c31", "title": "شقة 120 متر في الحي الثاني"}, "resident": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c21", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "counterpart": {"is_platform": false, "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c32", "name": "أحمد سامي", "avatar_url": null, "member_since": "2026-10-15", "has_confirmed_phone": true}, "note": null, "estimated_price": {"amount": "350.00", "currency": "EGP"}, "is_urgent": false, "request_reply_id": null, "allowed_actions": ["cancel", "reschedule"], "review": {"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "rating": 5}, "can_review": false, "created_at": "2026-12-08T09:00:00Z"}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول.", "code": "phone_required", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="action_not_allowed" {"message": "مينفعش تعمل كده دلوقتي. شوف الحاجات المسموحة.", "code": "action_not_allowed", "errors": {"allowed_actions": []}}
     * @response 409 scenario="already_booked" {"message": "عندك حجز لسه شغال هنا. تابعه من حجوزاتي.", "code": "already_booked", "errors": {}}
     * @response 422 scenario="too_many_open_bookings" {"message": "عندك أقصى عدد حجوزات شغالة. استنى حجز يخلص أو الغي واحد.", "code": "too_many_open_bookings", "errors": {"limit": 5}}
     * @response 422 scenario="bad_booking_time" {"message": "الميعاد ده بره مواعيد الحجز. اختار ساعة تانية.", "code": "bad_booking_time", "errors": {"reason": "outside_hours", "from_hour": 9, "to_hour": 21, "ahead_days": 30, "timezone": "Africa/Cairo"}}
     * @response 422 scenario="validation_failed" {"message": "راجع البيانات اللي دخلتها.", "code": "validation_failed", "errors": {"scheduled_at": ["الميعاد مطلوب."]}}
     */
    public function __invoke(StoreViewingRequest $request, BookViewing $bookViewing): BookingResource
    {
        // A model created in this request answers 201 by itself.
        return new BookingResource($bookViewing->handle($request->account(), $request->content(Property::class), $request->toData())->load(BookingRelations::SHOWN));
    }
}
