<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Places;

use App\Domains\Places\Actions\ShowPlacesOptions;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Places\PlacesOptionsResource;

/**
 * @group Places
 */
final class ShowPlacesOptionsController extends Controller
{
    /**
     * Places' options
     *
     * The active categories as a tree, with both names and their icons (Lucide names), and the
     * districts. Cached: ask once per app start.
     *
     * @unauthenticated
     *
     * @response {"data": {"categories": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c02", "slug": "restaurants", "name_ar": "مطاعم", "name_en": "Restaurants", "icon": "utensils", "children": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c03", "slug": "grills", "name_ar": "مشويات", "name_en": "Grills", "icon": "flame"}]}], "districts": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "city_id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c00", "name_ar": "الحي الثاني", "name_en": "Second District"}]}}
     */
    public function __invoke(ShowPlacesOptions $showPlacesOptions): PlacesOptionsResource
    {
        return new PlacesOptionsResource($showPlacesOptions->handle());
    }
}
