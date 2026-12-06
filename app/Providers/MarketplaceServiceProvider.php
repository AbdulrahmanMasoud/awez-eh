<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Geography\Models\District;
use App\Domains\Marketplace\Actions\ShowMarketplaceOptions;
use App\Domains\Marketplace\Events\UsedItemApproved;
use App\Domains\Marketplace\Events\UsedItemRejected;
use App\Domains\Marketplace\Events\UsedItemTakenDown;
use App\Domains\Marketplace\Listeners\NotifyOwnerOfReview;
use App\Domains\Marketplace\Models\UsedItem;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The marketplace's wiring: the {usedItem} route binding, the seller's notifications after a
 * review, and the options' cache, which goes whenever a district changes (a change of the
 * marketplace's settings forgets it in its own Action).
 */
final class MarketplaceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // The seller's routes take the item from the request, not as a controller argument.
        Route::model('usedItem', UsedItem::class);

        foreach ([UsedItemApproved::class, UsedItemRejected::class, UsedItemTakenDown::class] as $event) {
            Event::listen($event, NotifyOwnerOfReview::class);
        }

        District::saved(ShowMarketplaceOptions::forget(...));
        District::deleted(ShowMarketplaceOptions::forget(...));
    }
}
