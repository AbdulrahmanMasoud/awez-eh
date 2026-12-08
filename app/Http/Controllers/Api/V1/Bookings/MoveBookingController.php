<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\MoveBooking;
use App\Domains\Bookings\Enums\BookingMove;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Support\BookingParties;
use App\Domains\Bookings\Support\BookingRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bookings\MoveBookingRequest;
use App\Http\Resources\V1\Bookings\BookingResource;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * @group Bookings
 */
final class MoveBookingController extends Controller
{
    /**
     * Move a booking
     *
     * One of the two parties moves the booking a step. `allowed_actions` on the booking says
     * which moves the caller has now; any other answers 409.
     *
     * - `confirm`, `decline`: the owner or the craftsman answers a booking that is `requested`.
     * - `cancel`: either party, while it is `requested` or `confirmed` (a visit: also while the
     *   craftsman is on the way).
     * - `on-the-way`, `start`: the craftsman, on a confirmed visit.
     * - `complete`: the craftsman ends a visit in progress (it counts in their jobs done); the
     *   owner says a confirmed viewing took place.
     * - `no-show`: the owner or the craftsman, when the resident did not come: never before the
     *   booking's time.
     *
     * @urlParam booking string required The booking's id. Example: 019ad1c0-22bb-7c33-9d44-5e66f77a8b01
     * @urlParam move string required `confirm`, `decline`, `cancel`, `on-the-way`, `start`, `complete` or `no-show`. Example: confirm
     *
     * @response {"data": {"id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "kind": "service_visit", "status": "confirmed", "scheduled_at": "2026-12-12T13:00:00Z", "role": "counterpart", "subject": {"type": "provider", "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "title": "الأسطى حسن للسباكة"}, "resident": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c21", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "counterpart": {"is_platform": false, "id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c22", "name": "حسن محمود", "avatar_url": null, "member_since": "2026-11-02", "has_confirmed_phone": true}, "note": "تسريب في حوض المطبخ.", "estimated_price": {"amount": "350.00", "currency": "EGP"}, "is_urgent": false, "request_reply_id": null, "address": {"note": "عمارة 12، الدور التالت، شقة 5", "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}}, "address_hidden": false, "allowed_actions": ["cancel", "on-the-way", "start", "no-show", "reschedule"], "review": {"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "rating": 5}, "can_review": false, "created_at": "2026-12-08T09:00:00Z", "timeline": [{"kind": "status", "from_status": null, "to_status": "requested", "by": "resident", "note": null, "old_scheduled_at": null, "new_scheduled_at": null, "at": "2026-12-08T09:00:00Z"}, {"kind": "status", "from_status": "requested", "to_status": "confirmed", "by": "counterpart", "note": null, "old_scheduled_at": null, "new_scheduled_at": null, "at": "2026-12-08T09:20:00Z"}]}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="booking_move_not_allowed" {"message": "الحجز مش في حالة تسمح بكده دلوقتي.", "code": "booking_move_not_allowed", "errors": {}}
     */
    public function __invoke(MoveBookingRequest $request, Booking $booking, BookingMove $move, MoveBooking $moveBooking): BookingResource
    {
        $account = $request->account();
        // The policy let a party through; anyone else never gets here.
        $role = BookingParties::roleOf($booking, $account) ?? throw new ModelNotFoundException()->setModel(Booking::class, [$booking->id]);

        return new BookingResource($moveBooking->handle($booking, $move, $role, $account, $request->note())->load(BookingRelations::WITH_TIMELINE));
    }
}
