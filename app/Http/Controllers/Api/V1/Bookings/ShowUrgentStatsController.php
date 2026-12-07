<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\ShowUrgentStats;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Services\OwnProviderRequest;
use App\Http\Resources\V1\Bookings\UrgentStatsResource;

final class ShowUrgentStatsController extends Controller
{
    /**
     * My urgent record
     *
     * For a craftsman: how many urgent requests they were asked about (`received`), how many
     * they answered with an offer or a no, how many offers they made, how many were chosen, and
     * how long they take to answer on average, in seconds (null before the first answer).
     *
     * @response {"data": {"received": 14, "answered": 11, "offered": 8, "accepted": 5, "average_answer_seconds": 48}}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(OwnProviderRequest $request, ShowUrgentStats $showUrgentStats): UrgentStatsResource
    {
        return new UrgentStatsResource($showUrgentStats->handle($request->provider()));
    }
}
