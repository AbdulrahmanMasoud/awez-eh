<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Services\Actions\ShowProvider;
use App\Domains\Services\Models\Provider;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Services\ProviderResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * @group Craftsmen
 */
final class ShowProviderController extends Controller
{
    /**
     * A craftsman
     *
     * A published profile with its trades, price list, work photos, rating and verified badge, or
     * the signed-in craftsman's own in any status (with the exact pin). Anything else is not found.
     *
     * @unauthenticated
     *
     * @urlParam provider string required The profile's id. Example: 019ac3a0-11aa-7b22-8c33-9d44e55f6a7b
     *
     * @response {"data": {"id": "019ac3a0-11aa-7b22-8c33-9d44e55f6a7b", "is_favorite": false, "user_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c78", "display_name": "الأسطى محمود السباك", "bio": "تركيب وصيانة الأدوات الصحية وكشف التسريبات. خبرة 12 سنة.", "trades": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "slug": "plumber", "name": "سباك", "icon": "wrench", "is_primary": true}], "prices": [{"id": "019ac3a0-11ab-7002-9a10-1b2c3d4e5f61", "label": "تغيير خلاط", "price_from": {"amount": "150.00", "currency": "EGP"}, "price_to": {"amount": "250.00", "currency": "EGP"}, "unit": "job"}, {"id": "019ac3a0-11ab-7001-9a10-1b2c3d4e5f60", "label": "المعاينة", "price_from": {"amount": "100.00", "currency": "EGP"}, "price_to": null, "unit": "visit"}], "district": {"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "name": "الحي الثاني"}, "location": {"lat": 30.371, "lng": 30.509, "exact": false}, "service_radius_km": 10, "years_experience": 12, "is_available": false, "verified": true, "rating": {"average": "4.6", "count": 23}, "jobs_done": 41, "badges": ["verified", "top_rated"], "avatar": {"id": "019ac3a0-11ab-7003-9a10-1b2c3d4e5f62", "thumb_url": "https://media.awezeh.com/019ac3a0-11ab-7003-9a10-1b2c3d4e5f62/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac3a0-11ab-7003-9a10-1b2c3d4e5f62/conversions/photo-large.webp", "width": 800, "height": 800, "processing": false}, "work_photos": [{"id": "019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e", "thumb_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-thumb.webp", "large_url": "https://media.awezeh.com/019ac2f1-7b00-7c11-8d2e-3f4a5b6c7d8e/conversions/photo-large.webp", "width": 2560, "height": 1920, "processing": false}], "member_since": "2026-11-20", "published_at": "2026-12-04T09:00:00Z"}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(Request $request, Provider $provider, ShowProvider $showProvider): ProviderResource
    {
        $viewer = $request->user('sanctum');

        Gate::forUser($viewer instanceof User ? $viewer : null)->authorize('view', $provider);

        return new ProviderResource($showProvider->handle($provider));
    }
}
