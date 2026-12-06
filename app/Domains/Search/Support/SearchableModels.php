<?php

declare(strict_types=1);

namespace App\Domains\Search\Support;

use App\Domains\CityGuide\Models\GuideEntry;
use App\Domains\CityGuide\Models\NewsItem;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Services\Models\Provider;
use Illuminate\Database\Eloquent\Model;

/**
 * Every model residents search (SearchableText). An architecture test keeps the list complete.
 */
final class SearchableModels
{
    /** @var list<class-string<Model>> */
    public const array ALL = [
        Property::class,
        Provider::class,
        Place::class,
        UsedItem::class,
        ServiceRequest::class,
        GuideEntry::class,
        NewsItem::class,
    ];
}
