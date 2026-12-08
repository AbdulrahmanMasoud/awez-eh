<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Domains\Reviews\Actions\EditReview;
use App\Domains\Reviews\Models\Review;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reviews\UpdateReviewRequest;
use App\Http\Resources\V1\Reviews\ReviewResource;

/**
 * @group Reviews
 */
final class UpdateReviewController extends Controller
{
    /**
     * Edit my review
     *
     * Its writer, within 48 hours of writing it (a setting). The craftsman's rating follows.
     *
     * @urlParam review string required The review's id. Example: 019ad2c0-22bb-7c33-9d44-5e66f77a8b01
     *
     * @response {"data": {"id": "019ad2c0-22bb-7c33-9d44-5e66f77a8b01", "provider_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c11", "rating": 4, "comment": "شغل نضيف وفي الميعاد.", "reviewer": {"name": "منى إ."}, "reply": {"body": "شكرًا لحضرتك.", "at": "2026-12-11T12:00:00Z"}, "edited": true, "created_at": "2026-12-11T10:00:00Z", "is_hidden": false, "can_edit": true}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="review_edit_closed" {"message": "وقت تعديل التقييم عدّى.", "code": "review_edit_closed", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "راجع البيانات اللي دخلتها.", "code": "validation_failed", "errors": {"rating": ["التقييم مطلوب."]}}
     */
    public function __invoke(UpdateReviewRequest $request, Review $review, EditReview $editReview): ReviewResource
    {
        return new ReviewResource($editReview->handle($review, $request->rating(), $request->comment())->load(['reviewer', 'reviewable']));
    }
}
