<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Moderation;

use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Actions\ListOwnReports;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Moderation\ReportResource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Reports
 */
final class ListOwnReportsController extends Controller
{
    /**
     * My reports
     *
     * What the caller reported and where each report stands, the latest first, 20 a page.
     *
     * @queryParam cursor string The `next_cursor` of the previous page. No-example
     *
     * @response {"data": [{"id": "019ac7b0-33cc-7d44-9e55-6f77a88b9c03", "type": "request", "reported_id": "019ac6a0-11aa-7b22-8c33-4d55e66f7a01", "reason": "spam", "note": null, "status": "resolved", "created_at": "2026-12-09T10:00:00Z", "decided_at": "2026-12-09T11:30:00Z"}], "links": {"first": null, "last": null, "prev": null, "next": null}, "meta": {"path": "http://localhost:8020/api/v1/me/reports", "per_page": 20, "next_cursor": null, "prev_cursor": null}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     */
    public function __invoke(#[CurrentUser] User $user, ListOwnReports $listOwnReports): AnonymousResourceCollection
    {
        return ReportResource::collection($listOwnReports->handle($user));
    }
}
