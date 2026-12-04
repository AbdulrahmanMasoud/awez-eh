<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Services;

use App\Domains\Services\Actions\RequestVerification;
use App\Domains\Services\Support\ProviderRelations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Services\RequestVerificationRequest;
use App\Http\Resources\V1\Services\OwnProviderResource;

/**
 * @group Craftsmen
 */
final class RequestProviderVerificationController extends Controller
{
    /**
     * Ask for the verified badge
     *
     * A multipart form with the two sides of the national ID and, optionally, a photo of the
     * craftsman holding it. The images are stored privately, without their metadata; only the
     * moderators who decide open them, and they are deleted 30 days after the decision. A request
     * refused before may be sent again. Counts toward the hourly upload limit.
     *
     * @response {"data": {"id": "019ac3a0-11aa-7b22-8c33-9d44e55f6a7b", "verified": false, "verification": {"status": "pending", "rejection_reason": null, "requested_at": "2026-12-04T09:00:00Z", "decided_at": null}}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     * @response 409 scenario="verification_not_allowed" {"message": "طلب التوثيق مش متاح دلوقتي: فيه طلب مستني أو الملف متوثّق بالفعل.", "code": "verification_not_allowed", "errors": {"verification": "pending"}}
     * @response 422 scenario="validation_failed" {"message": "بعض البيانات المرسلة غير صحيحة.", "code": "validation_failed", "errors": {"id_back": ["ابعت صورة ضهر البطاقة."]}}
     * @response 422 scenario="unreadable_image" {"message": "مش قادرين نقرا الصورة دي. جرّب صورة تانية.", "code": "unreadable_image", "errors": {}}
     */
    public function __invoke(RequestVerificationRequest $request, RequestVerification $requestVerification): OwnProviderResource
    {
        return new OwnProviderResource($requestVerification->handle($request->provider(), $request->account(), $request->images())->load(ProviderRelations::SHOWN));
    }
}
