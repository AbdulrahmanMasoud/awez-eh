<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Geography\Models\District;
use App\Domains\Moderation\Contracts\DeletesDecidedDocuments;
use App\Domains\Places\Actions\DeleteClaimProofs;
use App\Domains\Places\Actions\ShowPlacesOptions;
use App\Domains\Places\Actions\SyncSearchTextOfPlaceCategory;
use App\Domains\Places\Events\PlaceApproved;
use App\Domains\Places\Events\PlaceClaimDecided;
use App\Domains\Places\Events\PlaceRejected;
use App\Domains\Places\Events\PlaceTakenDown;
use App\Domains\Places\Listeners\NotifyClaimantOfDecision;
use App\Domains\Places\Listeners\NotifyOwnerOfReview;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\Places\Models\PlaceOffer;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Routing\Route as MatchedRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Places' wiring: the {place} route binding and its items and offers bound inside their place,
 * the owner's and the claimant's notifications, the daily deletion of old proof, and the options'
 * cache, which goes whenever a category or a district changes.
 */
final class PlacesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([DeleteClaimProofs::class], DeletesDecidedDocuments::class);
    }

    public function boot(): void
    {
        Route::model('place', Place::class);
        // An item or an offer of another place answers as missing, whoever asks.
        Route::bind('placeItem', fn (string $id, MatchedRoute $route): PlaceItem => PlaceItem::query()->whereBelongsTo($this->placeOf($route, $id, PlaceItem::class))->findOrFail($id));
        Route::bind('placeOffer', fn (string $id, MatchedRoute $route): PlaceOffer => PlaceOffer::query()->whereBelongsTo($this->placeOf($route, $id, PlaceOffer::class))->findOrFail($id));

        foreach ([PlaceApproved::class, PlaceRejected::class, PlaceTakenDown::class] as $event) {
            Event::listen($event, NotifyOwnerOfReview::class);
        }

        Event::listen(PlaceClaimDecided::class, NotifyClaimantOfDecision::class);

        PlaceCategory::saved(ShowPlacesOptions::forget(...));
        // Places are searched by their category's name.
        PlaceCategory::updated(function (PlaceCategory $category): void {
            if ($category->wasChanged(['name_ar', 'name_en'])) {
                resolve(SyncSearchTextOfPlaceCategory::class)->handle($category);
            }
        });
        PlaceCategory::deleted(ShowPlacesOptions::forget(...));
        District::saved(ShowPlacesOptions::forget(...));
        District::deleted(ShowPlacesOptions::forget(...));
    }

    /**
     * The place an item or an offer is asked for under; anything that is not an id is missing.
     *
     * @param  class-string<PlaceItem|PlaceOffer>  $model
     */
    private function placeOf(MatchedRoute $route, string $id, string $model): Place
    {
        $place = $route->parameter('place');

        if (! $place instanceof Place || ! Str::isUuid($id)) {
            throw new ModelNotFoundException()->setModel($model, [$id]);
        }

        return $place;
    }
}
