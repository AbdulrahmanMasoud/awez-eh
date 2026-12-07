<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\BookingsServiceProvider;
use App\Providers\Filament\AdminPanelServiceProvider;
use App\Providers\IdentityServiceProvider;
use App\Providers\MarketplaceServiceProvider;
use App\Providers\ModerationServiceProvider;
use App\Providers\NotificationsServiceProvider;
use App\Providers\PlacesServiceProvider;
use App\Providers\RealEstateServiceProvider;
use App\Providers\RequestsServiceProvider;
use App\Providers\ReviewsServiceProvider;
use App\Providers\SearchServiceProvider;
use App\Providers\ServicesServiceProvider;

return [
    AppServiceProvider::class,
    AdminPanelServiceProvider::class,
    IdentityServiceProvider::class,
    MarketplaceServiceProvider::class,
    ModerationServiceProvider::class,
    NotificationsServiceProvider::class,
    PlacesServiceProvider::class,
    RealEstateServiceProvider::class,
    BookingsServiceProvider::class,
    RequestsServiceProvider::class,
    ReviewsServiceProvider::class,
    SearchServiceProvider::class,
    ServicesServiceProvider::class,
];
