<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Domains\Reviews\Actions\ReplyToReview;
use App\Domains\Reviews\Models\Review;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reviews\ReplyToReviewRequest;
use App\Http\Resources\V1\Reviews\ReviewResource;

/**
 * @group Reviews
 */
final class ReplyToReviewController extends Controller
{
    /**
     * Answer a review
     *
     * The craftsman the review is about, once. The answer shows under the review and is not
     * edited.
     *
     * @urlParam review string required The review's id. Example: 019ad2c0-22bb-7c33-9d44-5e66f77a8b01
     *
     * @response {"data": {"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "provider_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "rating": 5, "comment": "شغل نضيف وفي الميعاد.", "reviewer": {"name": "منى إ."}, "reply": {"body": "شكرًا لحضرتك، في الخدمة دايمًا.", "at": "2026-12-11T12:00:00Z"}, "edited": false, "created_at": "2026-12-11T10:00:00Z", "can_reply": false}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="review_already_answered" {"message": "رديت على التقييم ده قبل كده.", "code": "review_already_answered", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "راجع البيانات اللي دخلتها.", "code": "validation_failed", "errors": {"reply": ["الرد مطلوب."]}}
     */
    public function __invoke(ReplyToReviewRequest $request, Review $review, ReplyToReview $replyToReview): ReviewResource
    {
        return new ReviewResource($replyToReview->handle($review, $request->reply())->load(['reviewer', 'reviewable']));
    }
}
