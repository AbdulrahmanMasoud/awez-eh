<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\CreatePlaceOffer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Places\StorePlaceOfferRequest;
use App\Http\Resources\V1\Places\PlaceOfferResource;

/**
 * @group Places
 */
final class StorePlaceOfferController extends Controller
{
    /**
     * Add an offer
     *
     * An offer with its start and end. Offers are not reviewed. A place may have 5 offers that
     * have not ended yet (running or still to start; a setting). The owner's only.
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response 201 {"data": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c06", "title": "خصم ١٠٪ على مستحضرات التجميل", "description": null, "starts_at": "2026-12-01T22:00:00Z", "ends_at": "2026-12-20T22:00:00Z", "photo": null}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="not_editable" {"message": "الإعلان ده اتقفل (اتباع أو اتأجر أو اتأرشف) ومينفعش يتعدّل.", "code": "not_editable", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"ends_at": ["يجب أن يكون نهاية العرض تاريخًا لاحقًا للتاريخ بداية العرض."]}}
     * @response 422 scenario="too_many_active_offers" {"message": "وصلت لأقصى عدد عروض شغالة للمكان. استنى عرض يخلص أو امسح واحد.", "code": "too_many_active_offers", "errors": {"limit": 5}}
     * @response 422 scenario="upload_not_available" {"message": "صورة من الصور مش موجودة أو انتهت مدتها. ارفعها تاني.", "code": "upload_not_available", "errors": {}}
     */
    public function __invoke(StorePlaceOfferRequest $request, CreatePlaceOffer $createPlaceOffer): PlaceOfferResource
    {
        return new PlaceOfferResource($createPlaceOffer->handle($request->place(), $request->account(), $request->toData()));
    }
}
