<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Domains\Bookings\Actions\ListUrgentJobs;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Services\OwnProviderRequest;
use App\Http\Resources\V1\Bookings\UrgentJobResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ListUrgentJobsController extends Controller
{
    /**
     * Urgent requests for me
     *
     * For a craftsman: the urgent requests they are in now, the latest first: those waiting for
     * their answer (`state: waiting`, with `answer_until`) and those they offered on that the
     * resident has not decided. One that was taken, cancelled or closed is no longer listed. Of
     * the place it shows about where it is and how far; who asks and the address come with the
     * booking, once the craftsman is chosen. Not found when the account has no profile.
     *
     * @response {"data": [{"booking_id": "019ad1c0-22bb-7c33-9d44-5e66f77a8b01", "state": "waiting", "trade": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "name": "سباك"}, "note": "ماسورة المطبخ اتكسرت والمية مغرقة الأرض.", "photos": [{"id": "019ad1c1-33cc-7d44-8e55-6f77a88b9c04", "thumb_url": "https://media.awezeh.com/019ad1c1-33cc-7d44-8e55-6f77a88b9c04/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ad1c1-33cc-7d44-8e55-6f77a88b9c04/conversions/photo-large.webp", "width": 1600, "height": 1200, "processing": false}], "area": {"lat": 30.371, "lng": 30.509, "exact": false}, "distance_m": 1200, "round": 1, "asked_at": "2026-12-13T20:00:02Z", "answer_until": "2026-12-13T20:03:02Z", "eta_minutes": 25, "price": {"amount": "300.00", "currency": "EGP"}, "allowed_actions": ["offer", "decline"]}]}
     * @response 401 scenario="unauthenticated" {"message": "سجّل الدخول أولًا.", "code": "unauthenticated", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(OwnProviderRequest $request, ListUrgentJobs $listUrgentJobs): AnonymousResourceCollection
    {
        return UrgentJobResource::collection($listUrgentJobs->handle($request->provider()));
    }
}
