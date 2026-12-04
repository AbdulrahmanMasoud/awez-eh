<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\SetOpeningHours;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Places\SetOpeningHoursRequest;
use App\Http\Resources\V1\Places\OwnPlaceResource;

/**
 * @group Places
 */
final class SetOpeningHoursController extends Controller
{
    /**
     * Set the week's hours
     *
     * Replaces the place's whole week. Times are Cairo wall-clock times. A closing time not later
     * than the opening time is on the next day; the same time twice is 24 hours. Hours are not
     * reviewed: a published place stays public.
     *
     * @urlParam place string required The place's id. Example: 019ac3b0-22bb-7c33-9d44-0e55f66a7b8c
     *
     * @response {"data": {"id": "019ac3b0-22bb-7c33-9d44-0e55f66a7b8c", "status": "published", "allowed_actions": ["pause", "archive"], "opening": {"is_open": true, "always_open": false, "open_until": "2026-12-04T21:00:00Z", "opens_at_next": null, "label": "يقفل 11:00 م"}, "hours": [{"weekday": 0, "opens_at": "09:00", "closes_at": "23:00"}]}}
     * @response 403 scenario="forbidden" {"message": "غير مسموح لك بهذا الإجراء.", "code": "forbidden", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="not_editable" {"message": "الإعلان ده اتقفل (اتباع أو اتأجر أو اتأرشف) ومينفعش يتعدّل.", "code": "not_editable", "errors": {}}
     * @response 422 scenario="opening_hours_overlap" {"message": "فيه فترتين في المواعيد داخلين في بعض. راجع المواعيد.", "code": "opening_hours_overlap", "errors": {}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"hours.0.opens_at": ["لا يتطابق وقت الفتح مع الشكل H:i."]}}
     */
    public function __invoke(SetOpeningHoursRequest $request, SetOpeningHours $setOpeningHours): OwnPlaceResource
    {
        return new OwnPlaceResource($setOpeningHours->handle($request->place(), $request->account(), $request->shifts()));
    }
}
