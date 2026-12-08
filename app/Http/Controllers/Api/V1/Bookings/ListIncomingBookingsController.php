<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\ListBookings;
use App\Domains\Bookings\Enums\BookingActor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bookings\ListBookingsRequest;
use App\Http\Resources\V1\Bookings\BookingResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Bookings
 */
final class ListIncomingBookingsController extends Controller
{
    /**
     * Bookings made with me
     *
     * What others booked with the account: viewings of its properties and visits asked of it as
     * a craftsman, the latest first, 20 a page, of one status or of all. Viewings of a property
     * the platform brokers are not here: the platform runs them.
     *
     * @response {"data": [{"id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "kind": "service_visit", "status": "confirmed", "scheduled_at": "2026-12-12T13:00:00Z", "role": "counterpart", "subject": {"type": "provider", "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "title": "الأسطى حسن للسباكة"}, "resident": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c21", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "counterpart": {"is_platform": false, "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c22", "name": "حسن محمود", "avatar_url": null, "member_since": "2026-11-02", "has_confirmed_phone": true}, "note": "تسريب في حوض المطبخ.", "estimated_price": {"amount": "350.00", "currency": "EGP"}, "is_urgent": false, "request_reply_id": null, "address": {"note": "عمارة 12، الدور التالت، شقة 5", "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}}, "address_hidden": false, "allowed_actions": ["cancel", "on-the-way", "start", "no-show", "reschedule"], "review": {"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "rating": 5}, "can_review": false, "created_at": "2026-12-08T09:00:00Z"}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/bookings/incoming", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(ListBookingsRequest $request, ListBookings $listBookings): AnonymousResourceCollection
    {
        return BookingResource::collection($listBookings->handle($request->account(), BookingActor::Counterpart, $request->status()));
    }
}
