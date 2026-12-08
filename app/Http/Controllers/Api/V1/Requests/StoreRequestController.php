<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domains\Requests\Actions\CreateRequest;
use App\Domains\Requests\Support\RequestRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Requests\StoreRequestRequest;
use App\Http\Resources\V1\Requests\RequestResource;

/**
 * @group Requests
 */
final class StoreRequestController extends Controller
{
    /**
     * Write a request
     *
     * "What do you want": the resident writes what they need. It is open at once (requests are not
     * reviewed) and expires after 7 days. Who is told depends on `area`: craftsmen of the trade who
     * reach the place for `services`, owners of places of the category for `places`, owners of
     * properties there and the platform's sales team for `real_estate`; `marketplace` and `other`
     * requests are told to nobody and appear in the public feed (GET /requests/open). Needs a
     * confirmed phone number, within the account's limits (3 open requests, 5 new a day).
     *
     * @response 201 {"data": {"id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "area": "services", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "place_category": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c05", "name": "صيدليات"}, "body": "محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.", "budget": {"amount": "500.00", "currency": "EGP"}, "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.370512, "lng": 30.508531, "exact": true}, "status": "open", "expires_at": "2026-12-15T09:00:00Z", "photos": [{"id": "019ac6a2-33cc-7d44-8e55-6f77a88b9c03", "thumb_url": "https://media.awezeh.com/019ac6a2-33cc-7d44-8e55-6f77a88b9c03/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac6a2-33cc-7d44-8e55-6f77a88b9c03/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "requester": {"id": "019ac3a0-77aa-7b11-8c22-3d44e55f6a01", "name": "منى إبراهيم", "avatar_url": null, "member_since": "2026-11-20", "has_confirmed_phone": true}, "mine": true, "created_at": "2026-12-08T09:00:00Z", "replies_count": 1, "views_count": 3, "closed_at": null, "hidden": false, "allowed_actions": ["close"]}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول عشان الناس تقدر توصلك.", "code": "phone_required", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"body": ["متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات."]}}
     * @response 422 scenario="too_many_open_requests" {"message": "عندك أقصى عدد طلبات مفتوحة. اقفل طلب قديم الأول.", "code": "too_many_open_requests", "errors": {"limit": 3}}
     * @response 422 scenario="too_many_new_requests" {"message": "كتبت أقصى عدد طلبات النهارده. جرّب بكرة.", "code": "too_many_new_requests", "errors": {"limit": 5}}
     * @response 422 scenario="upload_not_available" {"message": "صورة من الصور مش موجودة أو انتهت مدتها. ارفعها تاني.", "code": "upload_not_available", "errors": {}}
     * @response 422 scenario="too_many_files" {"message": "وصلت لأقصى عدد صور هنا.", "code": "too_many_files", "errors": {"limit": 3}}
     */
    public function __invoke(StoreRequestRequest $request, CreateRequest $createRequest): RequestResource
    {
        // A model created in this request answers 201 by itself.
        return new RequestResource($createRequest->handle($request->account(), $request->toData())->load(RequestRelations::SHOWN));
    }
}
