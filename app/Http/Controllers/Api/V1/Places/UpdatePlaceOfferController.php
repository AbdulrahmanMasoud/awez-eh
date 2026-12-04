<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\UpdatePlaceOffer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Places\UpdatePlaceOfferRequest;
use App\Http\Resources\V1\Places\PlaceOfferResource;

/**
 * @group Places
 */
final class UpdatePlaceOfferController extends Controller
{
    /**
     * Edit an offer
     *
     * Changes only the fields sent. The owner's only; an offer of another place is not found.
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     * @urlParam placeOffer string required The offer's id. Example: 019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c06
     *
     * @response {"data": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c06", "title": "خصم ١٠٪ على مستحضرات التجميل", "description": null, "starts_at": "2026-12-01T22:00:00Z", "ends_at": "2026-12-20T22:00:00Z", "photo": null}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="not_editable" {"message": "الإعلان ده اتقفل (اتباع أو اتأجر أو اتأرشف) ومينفعش يتعدّل.", "code": "not_editable", "errors": {}}
     */
    public function __invoke(UpdatePlaceOfferRequest $request, UpdatePlaceOffer $updatePlaceOffer): PlaceOfferResource
    {
        return new PlaceOfferResource($updatePlaceOffer->handle($request->offer(), $request->account(), $request->toData()));
    }
}
