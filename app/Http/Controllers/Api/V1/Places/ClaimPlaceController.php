<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\ClaimPlace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Places\ClaimPlaceRequest;
use App\Http\Resources\V1\Places\PlaceClaimResource;

/**
 * @group Places
 */
final class ClaimPlaceController extends Controller
{
    /**
     * Claim a place
     *
     * For a published place nobody owns yet (`claimable: true`): a multipart form with a note and
     * one to three photos of proof (the shop's sign with the owner, or its commercial register).
     * The proof is stored privately, without its metadata; only the moderators who decide open it,
     * and it is deleted 30 days after the decision. A moderator approves (the place is then the
     * resident's) or refuses with a reason; the resident is notified. One claim per place may wait
     * at a time. Needs a confirmed phone number. Counts toward the hourly upload limit.
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response 201 {"data": {"id": "019ac3c1-33cc-7d44-8e55-1f66a77b8c9d", "place": {"id": "019ac3b0-22bb-7c33-9d44-0e55f66a7b8c", "name": "صيدلية الشفاء"}, "note": "أنا صاحب الصيدلية ومعايا السجل التجاري.", "status": "pending", "rejection_reason": null, "created_at": "2026-12-04T09:00:00Z", "decided_at": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول عشان الناس تقدر توصلك.", "code": "phone_required", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="place_already_owned" {"message": "المكان ده له صاحب بالفعل.", "code": "place_already_owned", "errors": {}}
     * @response 409 scenario="claim_exists" {"message": "عندك طلب ملكية للمكان ده مستني المراجعة.", "code": "claim_exists", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"proof": ["ابعت صورة إثبات واحدة على الأقل."]}}
     * @response 422 scenario="unreadable_image" {"message": "مش قادرين نقرا الصورة دي. جرّب صورة تانية.", "code": "unreadable_image", "errors": {}}
     */
    public function __invoke(ClaimPlaceRequest $request, ClaimPlace $claimPlace): PlaceClaimResource
    {
        return new PlaceClaimResource($claimPlace->handle($request->place(), $request->account(), $request->note(), $request->proof())->load('place'));
    }
}
