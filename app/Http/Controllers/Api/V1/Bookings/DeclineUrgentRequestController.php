<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\AnswerUrgentBooking;
use App\Domains\Bookings\Enums\UrgentAnswer;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Support\UrgentRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bookings\AnswerUrgentRequest;
use App\Http\Resources\V1\Bookings\UrgentJobResource;

final class DeclineUrgentRequestController extends Controller
{
    /**
     * Decline an urgent request
     *
     * A craftsman who was asked says no. When everyone asked in a round said no, the next
     * nearest are asked without waiting for the window to end.
     *
     * @urlParam booking string required The urgent request's id. Example: 019ad1c0-22bb-7c33-9d44-5e66f77a8b01
     *
     * @response {"data": {"booking_id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "state": "declined", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "note": "ماسورة المطبخ اتكسرت والمية مغرقة الأرض.", "photos": [{"id": "019ad1c1-33cc-7d44-8e55-6f77a88b9c04", "thumb_url": "https://media.awezeh.com/019ad1c1-33cc-7d44-8e55-6f77a88b9c04/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ad1c1-33cc-7d44-8e55-6f77a88b9c04/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "area": {"lat": 30.371, "lng": 30.509, "exact": false}, "distance_m": 1200, "round": 1, "asked_at": "2026-12-13T20:00:02Z", "answer_until": "2026-12-13T20:03:02Z", "eta_minutes": 25, "price": {"amount": "300.00", "currency": "EGP"}, "allowed_actions": []}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="urgent_closed" {"message": "الطلب المستعجل ده اتقفل.", "code": "urgent_closed", "errors": {}}
     * @response 409 scenario="urgent_already_answered" {"message": "رديت على الطلب ده قبل كده.", "code": "urgent_already_answered", "errors": {}}
     * @response 409 scenario="urgent_window_closed" {"message": "وقت الرد على الطلب ده خلص.", "code": "urgent_window_closed", "errors": {}}
     */
    public function __invoke(AnswerUrgentRequest $request, Booking $booking, AnswerUrgentBooking $answerUrgentBooking): UrgentJobResource
    {
        return new UrgentJobResource($answerUrgentBooking->handle($request->account(), $booking, UrgentAnswer::Decline)->load(UrgentRelations::JOB));
    }
}
