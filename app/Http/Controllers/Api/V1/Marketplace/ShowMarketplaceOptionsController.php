<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Domains\Marketplace\Actions\ShowMarketplaceOptions;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Marketplace\MarketplaceOptionsResource;

/**
 * @group Marketplace
 */
final class ShowMarketplaceOptionsController extends Controller
{
    /**
     * Options
     *
     * What the marketplace's screens offer: the categories and the conditions with their Arabic
     * and English labels and a Lucide icon each, the districts, and what may not be sold here
     * (show it before a resident lists an item). Cached; it changes when an admin changes a
     * district or the marketplace's settings.
     *
     * @unauthenticated
     *
     * @response {"data": {"categories": [{"value": "furniture", "label_ar": "أثاث", "label_en": "Furniture", "icon": "sofa"}], "conditions": [{"value": "like_new", "label_ar": "زي الجديد", "label_en": "Like new", "icon": "badge-check"}], "districts": [{"id": "019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01", "city_id": "019ac0d2-4b1d-7b02-9a11-2c3d4e5f6a7b", "name_ar": "الحي الثاني", "name_en": "Second District"}], "prohibited_items": [{"name_ar": "أسلحة", "name_en": "Weapons"}]}}
     */
    public function __invoke(ShowMarketplaceOptions $showMarketplaceOptions): MarketplaceOptionsResource
    {
        return new MarketplaceOptionsResource($showMarketplaceOptions->handle());
    }
}
