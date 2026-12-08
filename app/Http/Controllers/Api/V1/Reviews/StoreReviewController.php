<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Domains\Bookings\Models\Booking;
use App\Domains\Reviews\Actions\WriteReview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reviews\StoreReviewRequest;
use App\Http\Resources\V1\Reviews\ReviewResource;

/**
 * @group Reviews
 */
final class StoreReviewController extends Controller
{
    /**
     * Review a completed visit
     *
     * The booking's resident rates the craftsman from 1 to 5, with an optional comment, once,
     * within 14 days of the visit's completion (a setting). Only a completed visit of a craftsman
     * is reviewed; a viewing is not. The craftsman's rating changes at once.
     *
     * @urlParam booking string required The booking's id. Example: 019ad1c0-22bb-7c33-9d44-5e66f77a8b01
     *
     * @response 201 {"data": {"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "provider_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "rating": 5, "comment": "شغل نضيف وفي الميعاد.", "reviewer": {"name": "منى إ."}, "reply": {"body": "شكرًا لحضرتك.", "at": "2026-12-11T12:00:00Z"}, "edited": false, "created_at": "2026-12-11T10:00:00Z", "is_hidden": false, "can_edit": true}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="not_reviewable" {"message": "الحجز ده مينفعش يتقيّم.", "code": "not_reviewable", "errors": {}}
     * @response 409 scenario="already_reviewed" {"message": "قيّمت الحجز ده قبل كده.", "code": "already_reviewed", "errors": {}}
     * @response 409 scenario="review_window_closed" {"message": "وقت تقييم الزيارة دي عدّى.", "code": "review_window_closed", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "راجع البيانات اللي دخلتها.", "code": "validation_failed", "errors": {"rating": ["التقييم مطلوب."]}}
     */
    public function __invoke(StoreReviewRequest $request, Booking $booking, WriteReview $writeReview): ReviewResource
    {
        // A model created in this request answers 201 by itself.
        return new ReviewResource($writeReview->handle($request->account(), $booking, $request->rating(), $request->comment())->load(['reviewer', 'reviewable']));
    }
}
