<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Bookings\Events\BookingMoved;
use App\Domains\Geography\Models\District;
use App\Domains\Moderation\Contracts\DeletesDecidedDocuments;
use App\Domains\Services\Actions\DeleteVerificationDocuments;
use App\Domains\Services\Actions\ShowServicesOptions;
use App\Domains\Services\Actions\SyncSearchTextOfTrade;
use App\Domains\Services\Events\ProviderApproved;
use App\Domains\Services\Events\ProviderArchived;
use App\Domains\Services\Events\ProviderPaused;
use App\Domains\Services\Events\ProviderRejected;
use App\Domains\Services\Events\ProviderTakenDown;
use App\Domains\Services\Events\ProviderVerificationDecided;
use App\Domains\Services\Listeners\EndAvailabilityOfHiddenProvider;
use App\Domains\Services\Listeners\NotifyOwnerOfReview;
use App\Domains\Services\Listeners\NotifyProviderOfVerification;
use App\Domains\Services\Listeners\RefreshBadgesOfAnsweredBooking;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Domains\Services\Support\ProviderRating;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Craftsmen's wiring: the {provider} route binding, the rating's constants, the craftsman's
 * notifications after a review and a verification decision, and the options' cache, which goes
 * whenever a trade or a district changes.
 */
final class ServicesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([DeleteVerificationDocuments::class], DeletesDecidedDocuments::class);

        $this->app->bind(ProviderRating::class, fn (): ProviderRating => new ProviderRating(
            Config::integer('awez.services.rating.prior_count'),
            Config::integer('awez.services.rating.prior_stars'),
        ));
    }

    public function boot(): void
    {
        Route::model('provider', Provider::class);

        foreach ([ProviderApproved::class, ProviderRejected::class, ProviderTakenDown::class] as $event) {
            Event::listen($event, NotifyOwnerOfReview::class);
        }

        // A profile that leaves the public stops taking urgent jobs (step 4.2).
        foreach ([ProviderPaused::class, ProviderArchived::class, ProviderTakenDown::class, ProviderRejected::class] as $event) {
            Event::listen($event, EndAvailabilityOfHiddenProvider::class);
        }

        Event::listen(ProviderVerificationDecided::class, NotifyProviderOfVerification::class);
        // The time a craftsman takes to answer bookings is behind a badge (step 3.2).
        Event::listen(BookingMoved::class, RefreshBadgesOfAnsweredBooking::class);

        Trade::saved(ShowServicesOptions::forget(...));
        // Craftsmen are searched by their trades' names.
        Trade::updated(function (Trade $trade): void {
            if ($trade->wasChanged(['name_ar', 'name_en'])) {
                resolve(SyncSearchTextOfTrade::class)->handle($trade);
            }
        });
        Trade::deleted(ShowServicesOptions::forget(...));
        District::saved(ShowServicesOptions::forget(...));
        District::deleted(ShowServicesOptions::forget(...));
    }
}
