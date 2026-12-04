<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Services;

use App\Domains\Services\Actions\ShowServicesOptions;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Services\ServicesOptionsResource;

/**
 * @group Craftsmen
 */
final class ShowServicesOptionsController extends Controller
{
    /**
     * Craftsmen's options
     *
     * The active trades with both names and their icons (Lucide names), the price units with both
     * labels, the districts, and a profile's limits. Cached: ask once per app start.
     *
     * @unauthenticated
     *
     * @response {"data": {"trades": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "slug": "plumber", "name_ar": "سباك", "name_en": "Plumber", "icon": "wrench"}], "units": [{"value": "visit", "label_ar": "الزيارة", "label_en": "per visit"}], "districts": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "city_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c00", "name_ar": "الحي الثاني", "name_en": "Second District"}], "limits": {"trades": 5, "service_radius_km": {"min": 1, "max": 30}}}}
     */
    public function __invoke(ShowServicesOptions $showServicesOptions): ServicesOptionsResource
    {
        return new ServicesOptionsResource($showServicesOptions->handle());
    }
}
