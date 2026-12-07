<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Moderation;

use App\Domains\Moderation\Actions\ReportContent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Moderation\StoreReportRequest;
use App\Http\Resources\V1\Moderation\ReportResource;

/**
 * @group Reports
 */
final class StoreReportController extends Controller
{
    /**
     * Report something
     *
     * A listing, a craftsman, a place, a used item, a request, a reply or an account the caller
     * can see, and not their own. Needs a confirmed number. One open report per item: a second
     * answers 409 until a moderator decides the first. A request or a reply that enough residents
     * report is hidden at once and waits for a moderator; a listing waits for the moderator.
     *
     * @response 201 {"data": {"id": "019ac7b0-33cc-7d44-9e55-6f77a88b9c03", "type": "request", "reported_id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "reason": "spam", "note": "نفس الطلب متكرر كل يوم.", "status": "open", "created_at": "2026-12-09T10:00:00Z", "decided_at": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 403 scenario="phone_required" {"message": "أكّد رقم موبايلك الأول.", "code": "phone_required", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="already_reported" {"message": "بلّغت عن ده قبل كده، وبلاغك لسه بيتراجع.", "code": "already_reported", "errors": {}}
     * @response 422 scenario="too_many_reports" {"message": "وصلت للحد الأقصى من البلاغات النهاردة. جرّب بكرة.", "code": "too_many_reports", "errors": {"limit": 10}}
     */
    public function __invoke(StoreReportRequest $request, ReportContent $reportContent): ReportResource
    {
        $report = $reportContent->handle(
            $request->account(),
            $request->string('type')->toString(),
            $request->string('id')->toString(),
            $request->reason(),
            $request->filled('note') ? $request->string('note')->toString() : null,
        );

        // A model created in this request answers 201 by itself.
        return new ReportResource($report);
    }
}
