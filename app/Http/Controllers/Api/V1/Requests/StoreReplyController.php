<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domains\Requests\Actions\ReplyToRequest;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Support\RequestRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Requests\StoreReplyRequest;
use App\Http\Resources\V1\Requests\RequestReplyResource;

/**
 * @group Requests
 */
final class StoreReplyController extends Controller
{
    /**
     * Reply to a request
     *
     * An account the request was matched to, or any signed-in resident for a `marketplace` or
     * `other` request, answers it once, with an optional price. Only the request's owner and the
     * replier ever read the reply; the owner is notified. The owner cannot reply to their own.
     *
     * @urlParam serviceRequest string required The request's id. Example: 019ac6a0-11aa-7b22-8c33-4d55e66f7a01
     *
     * @response 201 {"data": {"id": "019ac6a1-22bb-7c33-8d44-5e66f77a8b02", "request_id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "body": "أقدر أجيلك خلال ساعة، والمعاينة مجانًا.", "offered_price": {"amount": "350.00", "currency": "EGP"}, "mine": true, "hidden": false, "replier": {"id": "019ac3a0-88bb-7c22-8d33-4e55f66a7b02", "name": "الأسطى محمود", "avatar_url": null, "member_since": "2026-11-21", "has_confirmed_phone": true, "provider": {"id": "019ac3b0-55ee-7f66-8a77-1b88c99d0e03", "display_name": "الأسطى محمود للسباكة", "verified": true}, "place": {"id": "019ac3c0-66ff-7a77-8b88-2c99d00e1f04", "name": "ورشة محمود للسباكة"}}, "created_at": "2026-12-08T09:20:00Z", "updated_at": "2026-12-08T09:20:00Z"}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="already_replied" {"message": "رديت على الطلب ده قبل كده. عدّل ردك.", "code": "already_replied", "errors": {}}
     * @response 409 scenario="request_not_open" {"message": "الطلب ده اتقفل أو مدته خلصت.", "code": "request_not_open", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"body": ["متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات."]}}
     */
    public function __invoke(StoreReplyRequest $request, ReplyToRequest $replyToRequest): RequestReplyResource
    {
        $reply = $replyToRequest->handle($request->content(ServiceRequest::class), $request->account(), $request->toData());

        // A model created in this request answers 201 by itself.
        return new RequestReplyResource($reply->load(['request', ...RequestRelations::REPLIER]));
    }
}
