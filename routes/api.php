<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingMove;
use App\Http\Controllers\Api\V1\Bookings\AcceptUrgentOfferController;
use App\Http\Controllers\Api\V1\Bookings\DeclineUrgentRequestController;
use App\Http\Controllers\Api\V1\Bookings\ListIncomingBookingsController;
use App\Http\Controllers\Api\V1\Bookings\ListOwnBookingsController;
use App\Http\Controllers\Api\V1\Bookings\ListUrgentJobsController;
use App\Http\Controllers\Api\V1\Bookings\MoveBookingController;
use App\Http\Controllers\Api\V1\Bookings\OfferOnUrgentRequestController;
use App\Http\Controllers\Api\V1\Bookings\RescheduleBookingController;
use App\Http\Controllers\Api\V1\Bookings\ShowBookingController;
use App\Http\Controllers\Api\V1\Bookings\ShowUrgentRequestController;
use App\Http\Controllers\Api\V1\Bookings\ShowUrgentStatsController;
use App\Http\Controllers\Api\V1\Bookings\StoreUrgentRequestController;
use App\Http\Controllers\Api\V1\Bookings\StoreViewingController;
use App\Http\Controllers\Api\V1\Bookings\StoreVisitController;
use App\Http\Controllers\Api\V1\Favorites\AddFavoriteController;
use App\Http\Controllers\Api\V1\Favorites\ListFavoritesController;
use App\Http\Controllers\Api\V1\Favorites\RemoveFavoriteController;
use App\Http\Controllers\Api\V1\Identity\BlockUserController;
use App\Http\Controllers\Api\V1\Identity\ConfirmPhoneController;
use App\Http\Controllers\Api\V1\Identity\DeleteAccountController;
use App\Http\Controllers\Api\V1\Identity\DeleteAvatarController;
use App\Http\Controllers\Api\V1\Identity\ListBlockedUsersController;
use App\Http\Controllers\Api\V1\Identity\SaveDeviceTokenController;
use App\Http\Controllers\Api\V1\Identity\ShowAccountController;
use App\Http\Controllers\Api\V1\Identity\ShowPhoneSignInChallengeController;
use App\Http\Controllers\Api\V1\Identity\SignInWithAppleController;
use App\Http\Controllers\Api\V1\Identity\SignInWithGoogleController;
use App\Http\Controllers\Api\V1\Identity\SignOutController;
use App\Http\Controllers\Api\V1\Identity\StartPhoneSignInController;
use App\Http\Controllers\Api\V1\Identity\StartPhoneVerificationController;
use App\Http\Controllers\Api\V1\Identity\UnblockUserController;
use App\Http\Controllers\Api\V1\Identity\UpdateAccountController;
use App\Http\Controllers\Api\V1\Identity\UpdateAvatarController;
use App\Http\Controllers\Api\V1\Identity\VerifyPhoneSignInController;
use App\Http\Controllers\Api\V1\Marketplace\ArchiveUsedItemController;
use App\Http\Controllers\Api\V1\Marketplace\ContactUsedItemSellerController;
use App\Http\Controllers\Api\V1\Marketplace\ListOwnUsedItemsController;
use App\Http\Controllers\Api\V1\Marketplace\ListUsedItemsController;
use App\Http\Controllers\Api\V1\Marketplace\MarkSoldUsedItemController;
use App\Http\Controllers\Api\V1\Marketplace\PauseUsedItemController;
use App\Http\Controllers\Api\V1\Marketplace\ResumeUsedItemController;
use App\Http\Controllers\Api\V1\Marketplace\ShareUsedItemController;
use App\Http\Controllers\Api\V1\Marketplace\ShowMarketplaceOptionsController;
use App\Http\Controllers\Api\V1\Marketplace\ShowUsedItemController;
use App\Http\Controllers\Api\V1\Marketplace\StoreUsedItemController;
use App\Http\Controllers\Api\V1\Marketplace\SubmitUsedItemController;
use App\Http\Controllers\Api\V1\Marketplace\UpdateUsedItemController;
use App\Http\Controllers\Api\V1\Media\DeleteUploadController;
use App\Http\Controllers\Api\V1\Media\ShowUploadController;
use App\Http\Controllers\Api\V1\Media\StoreUploadController;
use App\Http\Controllers\Api\V1\Moderation\ListOwnReportsController;
use App\Http\Controllers\Api\V1\Moderation\StoreReportController;
use App\Http\Controllers\Api\V1\Notifications\ListNotificationsController;
use App\Http\Controllers\Api\V1\Notifications\MarkNotificationsReadController;
use App\Http\Controllers\Api\V1\Notifications\ShowNotificationPreferencesController;
use App\Http\Controllers\Api\V1\Notifications\UpdateNotificationPreferencesController;
use App\Http\Controllers\Api\V1\Places\ArchivePlaceController;
use App\Http\Controllers\Api\V1\Places\ClaimPlaceController;
use App\Http\Controllers\Api\V1\Places\DeletePlaceItemController;
use App\Http\Controllers\Api\V1\Places\DeletePlaceOfferController;
use App\Http\Controllers\Api\V1\Places\ListOwnPlaceClaimsController;
use App\Http\Controllers\Api\V1\Places\ListOwnPlacesController;
use App\Http\Controllers\Api\V1\Places\ListPlaceItemsController;
use App\Http\Controllers\Api\V1\Places\ListPlaceOffersController;
use App\Http\Controllers\Api\V1\Places\ListPlacesController;
use App\Http\Controllers\Api\V1\Places\PausePlaceController;
use App\Http\Controllers\Api\V1\Places\ReorderPlaceItemsController;
use App\Http\Controllers\Api\V1\Places\ResumePlaceController;
use App\Http\Controllers\Api\V1\Places\SetOpeningHoursController;
use App\Http\Controllers\Api\V1\Places\SharePlaceController;
use App\Http\Controllers\Api\V1\Places\ShowPlaceController;
use App\Http\Controllers\Api\V1\Places\ShowPlacesOptionsController;
use App\Http\Controllers\Api\V1\Places\StorePlaceController;
use App\Http\Controllers\Api\V1\Places\StorePlaceItemController;
use App\Http\Controllers\Api\V1\Places\StorePlaceOfferController;
use App\Http\Controllers\Api\V1\Places\SubmitPlaceController;
use App\Http\Controllers\Api\V1\Places\UpdatePlaceController;
use App\Http\Controllers\Api\V1\Places\UpdatePlaceItemController;
use App\Http\Controllers\Api\V1\Places\UpdatePlaceOfferController;
use App\Http\Controllers\Api\V1\RealEstate\ArchivePropertyController;
use App\Http\Controllers\Api\V1\RealEstate\ContactPropertyOwnerController;
use App\Http\Controllers\Api\V1\RealEstate\ListOwnPropertiesController;
use App\Http\Controllers\Api\V1\RealEstate\ListPropertiesController;
use App\Http\Controllers\Api\V1\RealEstate\MarkRentedPropertyController;
use App\Http\Controllers\Api\V1\RealEstate\MarkSoldPropertyController;
use App\Http\Controllers\Api\V1\RealEstate\PausePropertyController;
use App\Http\Controllers\Api\V1\RealEstate\ResumePropertyController;
use App\Http\Controllers\Api\V1\RealEstate\SharePropertyController;
use App\Http\Controllers\Api\V1\RealEstate\ShowPropertyController;
use App\Http\Controllers\Api\V1\RealEstate\ShowRealEstateOptionsController;
use App\Http\Controllers\Api\V1\RealEstate\StorePropertyController;
use App\Http\Controllers\Api\V1\RealEstate\SubmitPropertyController;
use App\Http\Controllers\Api\V1\RealEstate\UpdatePropertyController;
use App\Http\Controllers\Api\V1\Requests\CloseRequestController;
use App\Http\Controllers\Api\V1\Requests\ListOpenRequestsController;
use App\Http\Controllers\Api\V1\Requests\ListOwnRequestsController;
use App\Http\Controllers\Api\V1\Requests\ListRepliedRequestsController;
use App\Http\Controllers\Api\V1\Requests\ListRequestsForMeController;
use App\Http\Controllers\Api\V1\Requests\ShowRequestController;
use App\Http\Controllers\Api\V1\Requests\StoreReplyController;
use App\Http\Controllers\Api\V1\Requests\StoreRequestController;
use App\Http\Controllers\Api\V1\Requests\UpdateReplyController;
use App\Http\Controllers\Api\V1\Reviews\ListProviderReviewsController;
use App\Http\Controllers\Api\V1\Reviews\ReplyToReviewController;
use App\Http\Controllers\Api\V1\Reviews\StoreReviewController;
use App\Http\Controllers\Api\V1\Reviews\UpdateReviewController;
use App\Http\Controllers\Api\V1\Search\SearchEverythingController;
use App\Http\Controllers\Api\V1\Search\SuggestSearchesController;
use App\Http\Controllers\Api\V1\Services\ArchiveOwnProviderController;
use App\Http\Controllers\Api\V1\Services\ContactProviderController;
use App\Http\Controllers\Api\V1\Services\ListProvidersController;
use App\Http\Controllers\Api\V1\Services\PauseOwnProviderController;
use App\Http\Controllers\Api\V1\Services\RequestProviderVerificationController;
use App\Http\Controllers\Api\V1\Services\ResumeOwnProviderController;
use App\Http\Controllers\Api\V1\Services\SetOwnProviderAvailabilityController;
use App\Http\Controllers\Api\V1\Services\ShareProviderController;
use App\Http\Controllers\Api\V1\Services\ShowOwnProviderController;
use App\Http\Controllers\Api\V1\Services\ShowProviderController;
use App\Http\Controllers\Api\V1\Services\ShowServicesOptionsController;
use App\Http\Controllers\Api\V1\Services\StoreProviderController;
use App\Http\Controllers\Api\V1\Services\SubmitOwnProviderController;
use App\Http\Controllers\Api\V1\Services\UpdateProviderController;
use App\Http\Controllers\Api\V1\Web\ShowAppConfigController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePhoneIsConfirmed;
use Illuminate\Support\Facades\Route;

// Laravel adds the `api` prefix and middleware group to this file.
Route::prefix('v1')->name('api.v1.')->middleware('throttle:api')->group(function (): void {
    Route::post('auth/google', SignInWithGoogleController::class)->name('auth.google');
    Route::post('auth/apple', SignInWithAppleController::class)->name('auth.apple');
    // Signing in with a phone number (step 4.5).
    Route::post('auth/phone/start', StartPhoneSignInController::class)->name('auth.phone.start');
    Route::post('auth/phone/verify', VerifyPhoneSignInController::class)->name('auth.phone.verify');
    Route::get('auth/phone/challenges/{challenge}', ShowPhoneSignInChallengeController::class)->whereUuid('challenge')->name('auth.phone.challenge');

    // What the app asks at start (step 4.0).
    Route::get('app/config', ShowAppConfigController::class)->name('app.config');

    // Public: published properties, and a signed-in owner's own through the same route.
    Route::get('properties', ListPropertiesController::class)->name('properties.index');
    Route::get('properties/{property}', ShowPropertyController::class)->name('properties.show');
    Route::get('properties/{property}/share', SharePropertyController::class)->name('properties.share');
    Route::get('real-estate/options', ShowRealEstateOptionsController::class)->name('real-estate.options');

    // Public: published craftsmen, and a signed-in craftsman's own profile through the same route.
    Route::get('providers', ListProvidersController::class)->name('providers.index');
    Route::get('providers/{provider}', ShowProviderController::class)->name('providers.show');
    Route::get('providers/{provider}/share', ShareProviderController::class)->name('providers.share');
    Route::get('providers/{provider}/reviews', ListProviderReviewsController::class)->name('providers.reviews');
    Route::get('services/options', ShowServicesOptionsController::class)->name('services.options');

    // Public: published places with their items and offers, and a signed-in owner's own through the same routes.
    Route::get('places', ListPlacesController::class)->name('places.index');
    Route::get('places/options', ShowPlacesOptionsController::class)->name('places.options');
    Route::get('places/{place}', ShowPlaceController::class)->name('places.show');
    Route::get('places/{place}/share', SharePlaceController::class)->name('places.share');
    Route::get('places/{place}/items', ListPlaceItemsController::class)->name('places.items.index');
    Route::get('places/{place}/offers', ListPlaceOffersController::class)->name('places.offers.index');

    // Public: published used items, and a signed-in seller's own through the same route.
    Route::get('used-items', ListUsedItemsController::class)->name('used-items.index');
    Route::get('used-items/{usedItem}', ShowUsedItemController::class)->name('used-items.show');
    Route::get('used-items/{usedItem}/share', ShareUsedItemController::class)->name('used-items.share');
    Route::get('marketplace/options', ShowMarketplaceOptionsController::class)->name('marketplace.options');

    // Public: one search of every kind of published content, and suggestions while typing, which
    // are asked at typing speed and so have a budget of their own.
    Route::get('search', SearchEverythingController::class)->name('search');
    Route::get('search/suggest', SuggestSearchesController::class)->withoutMiddleware('throttle:api')->middleware('throttle:suggest')->name('search.suggest');

    // Every route here answers for the token's own account. The ids they take are checked by
    // their policies: the account's own uploads (PendingUploadPolicy), properties (PropertyPolicy),
    // craftsmen (ProviderPolicy), places (PlacePolicy; an item or an offer is found inside its place),
    // used items (UsedItemPolicy), requests (ServiceRequestPolicy) and replies (RequestReplyPolicy).
    Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function (): void {
        Route::post('auth/sign-out', SignOutController::class)->name('auth.sign-out');

        Route::get('me', ShowAccountController::class)->name('me.show');
        Route::patch('me', UpdateAccountController::class)->name('me.update');
        Route::delete('me', DeleteAccountController::class)->name('me.destroy');
        Route::post('me/phone', StartPhoneVerificationController::class)->name('me.phone.start');
        Route::post('me/phone/confirm', ConfirmPhoneController::class)->name('me.phone.confirm');
        Route::put('me/device-token', SaveDeviceTokenController::class)->name('me.device-token');
        Route::get('me/notifications', ListNotificationsController::class)->name('me.notifications');
        Route::post('me/notifications/read', MarkNotificationsReadController::class)->name('me.notifications.read');
        Route::get('me/notification-preferences', ShowNotificationPreferencesController::class)->name('me.notification-preferences.show');
        Route::patch('me/notification-preferences', UpdateNotificationPreferencesController::class)->name('me.notification-preferences.update');
        Route::put('me/avatar', UpdateAvatarController::class)->middleware('throttle:uploads')->name('me.avatar.update');
        Route::delete('me/avatar', DeleteAvatarController::class)->name('me.avatar.destroy');

        Route::post('uploads', StoreUploadController::class)->middleware([EnsurePhoneIsConfirmed::class, 'throttle:uploads'])->name('uploads.store');
        // Someone else's upload answers 404, as a missing one (PendingUploadPolicy).
        Route::get('uploads/{upload}', ShowUploadController::class)->name('uploads.show');
        Route::delete('uploads/{upload}', DeleteUploadController::class)->name('uploads.destroy');

        Route::get('me/properties', ListOwnPropertiesController::class)->name('me.properties');
        Route::post('properties', StorePropertyController::class)->name('properties.store');
        Route::patch('properties/{property}', UpdatePropertyController::class)->name('properties.update');
        Route::post('properties/{property}/submit', SubmitPropertyController::class)->name('properties.submit');
        Route::post('properties/{property}/pause', PausePropertyController::class)->name('properties.pause');
        Route::post('properties/{property}/resume', ResumePropertyController::class)->name('properties.resume');
        Route::post('properties/{property}/sold', MarkSoldPropertyController::class)->name('properties.sold');
        Route::post('properties/{property}/rented', MarkRentedPropertyController::class)->name('properties.rented');
        Route::post('properties/{property}/archive', ArchivePropertyController::class)->name('properties.archive');
        Route::post('properties/{property}/contact', ContactPropertyOwnerController::class)->middleware([EnsurePhoneIsConfirmed::class, 'throttle:contact'])->name('properties.contact');

        // The craftsman's profile is the token's own account's: these routes take no id.
        Route::get('me/provider', ShowOwnProviderController::class)->name('me.provider.show');
        Route::post('me/provider', StoreProviderController::class)->name('me.provider.store');
        Route::patch('me/provider', UpdateProviderController::class)->name('me.provider.update');
        Route::post('me/provider/submit', SubmitOwnProviderController::class)->name('me.provider.submit');
        Route::post('me/provider/pause', PauseOwnProviderController::class)->name('me.provider.pause');
        Route::post('me/provider/resume', ResumeOwnProviderController::class)->name('me.provider.resume');
        Route::post('me/provider/archive', ArchiveOwnProviderController::class)->name('me.provider.archive');
        // Craftsman mode (step 4.2): available for urgent jobs, the ones asked of this craftsman, their record.
        Route::put('me/provider/availability', SetOwnProviderAvailabilityController::class)->name('me.provider.availability');
        Route::get('me/provider/urgent', ListUrgentJobsController::class)->name('me.provider.urgent');
        Route::get('me/provider/urgent-stats', ShowUrgentStatsController::class)->name('me.provider.urgent-stats');
        Route::post('me/provider/verification', RequestProviderVerificationController::class)->middleware('throttle:uploads')->name('me.provider.verification');
        Route::post('providers/{provider}/contact', ContactProviderController::class)->middleware([EnsurePhoneIsConfirmed::class, 'throttle:contact'])->name('providers.contact');

        Route::get('me/places', ListOwnPlacesController::class)->name('me.places');
        Route::get('me/place-claims', ListOwnPlaceClaimsController::class)->name('me.place-claims');
        Route::post('places', StorePlaceController::class)->name('places.store');
        Route::patch('places/{place}', UpdatePlaceController::class)->name('places.update');
        Route::post('places/{place}/submit', SubmitPlaceController::class)->name('places.submit');
        Route::post('places/{place}/pause', PausePlaceController::class)->name('places.pause');
        Route::post('places/{place}/resume', ResumePlaceController::class)->name('places.resume');
        Route::post('places/{place}/archive', ArchivePlaceController::class)->name('places.archive');
        Route::post('places/{place}/claim', ClaimPlaceController::class)->middleware('throttle:uploads')->name('places.claim');
        Route::put('places/{place}/hours', SetOpeningHoursController::class)->name('places.hours');
        Route::post('places/{place}/items', StorePlaceItemController::class)->name('places.items.store');
        Route::put('places/{place}/items/order', ReorderPlaceItemsController::class)->name('places.items.order');
        Route::patch('places/{place}/items/{placeItem}', UpdatePlaceItemController::class)->name('places.items.update');
        Route::delete('places/{place}/items/{placeItem}', DeletePlaceItemController::class)->name('places.items.destroy');
        Route::post('places/{place}/offers', StorePlaceOfferController::class)->name('places.offers.store');
        Route::patch('places/{place}/offers/{placeOffer}', UpdatePlaceOfferController::class)->name('places.offers.update');
        Route::delete('places/{place}/offers/{placeOffer}', DeletePlaceOfferController::class)->name('places.offers.destroy');

        Route::get('me/used-items', ListOwnUsedItemsController::class)->name('me.used-items');
        Route::post('used-items', StoreUsedItemController::class)->name('used-items.store');
        Route::patch('used-items/{usedItem}', UpdateUsedItemController::class)->name('used-items.update');
        Route::post('used-items/{usedItem}/submit', SubmitUsedItemController::class)->name('used-items.submit');
        Route::post('used-items/{usedItem}/pause', PauseUsedItemController::class)->name('used-items.pause');
        Route::post('used-items/{usedItem}/resume', ResumeUsedItemController::class)->name('used-items.resume');
        Route::post('used-items/{usedItem}/sold', MarkSoldUsedItemController::class)->name('used-items.sold');
        Route::post('used-items/{usedItem}/archive', ArchiveUsedItemController::class)->name('used-items.archive');
        Route::post('used-items/{usedItem}/contact', ContactUsedItemSellerController::class)->middleware([EnsurePhoneIsConfirmed::class, 'throttle:contact'])->name('used-items.contact');

        // Requests ("what do you want"). A request is read by its owner, by the accounts it was
        // matched to and, for the public areas, by every signed-in resident (ServiceRequestPolicy);
        // a reply by its author and the request's owner only (RequestReplyPolicy).
        Route::get('me/requests', ListOwnRequestsController::class)->name('me.requests');
        Route::get('me/request-replies', ListRepliedRequestsController::class)->name('me.request-replies');
        Route::post('requests', StoreRequestController::class)->name('requests.store');
        Route::get('requests/for-me', ListRequestsForMeController::class)->name('requests.for-me');
        Route::get('requests/open', ListOpenRequestsController::class)->name('requests.open');
        Route::get('requests/{serviceRequest}', ShowRequestController::class)->name('requests.show');
        Route::post('requests/{serviceRequest}/close', CloseRequestController::class)->name('requests.close');
        Route::post('requests/{serviceRequest}/replies', StoreReplyController::class)->middleware(EnsurePhoneIsConfirmed::class)->name('requests.replies.store');
        Route::patch('requests/{serviceRequest}/replies/{reply}', UpdateReplyController::class)->middleware(EnsurePhoneIsConfirmed::class)->name('requests.replies.update');

        // Bookings: a viewing of a property or a craftsman's visit, read and moved by its two
        // parties only (BookingPolicy); to anyone else it does not exist.
        Route::post('properties/{property}/viewings', StoreViewingController::class)->middleware(EnsurePhoneIsConfirmed::class)->name('properties.viewings.store');
        Route::post('providers/{provider}/bookings', StoreVisitController::class)->middleware(EnsurePhoneIsConfirmed::class)->name('providers.bookings.store');
        Route::get('me/bookings', ListOwnBookingsController::class)->name('me.bookings');
        Route::get('me/bookings/incoming', ListIncomingBookingsController::class)->name('me.bookings.incoming');
        Route::get('bookings/{booking}', ShowBookingController::class)->name('bookings.show');
        // Reviews: after a completed visit only, by its resident; answered once by the craftsman.
        Route::post('bookings/{booking}/review', StoreReviewController::class)->name('bookings.review');
        Route::patch('reviews/{review}', UpdateReviewController::class)->name('reviews.update');
        Route::post('reviews/{review}/reply', ReplyToReviewController::class)->name('reviews.reply');
        Route::post('bookings/{booking}/reschedule', RescheduleBookingController::class)->name('bookings.reschedule');
        Route::post('bookings/{booking}/{move}', MoveBookingController::class)->whereIn('move', BookingMove::values())->name('bookings.move');

        // "A craftsman in 30 minutes" (step 3.3): an urgent request is followed and decided by the
        // resident who made it (BookingPolicy::chooseCraftsman) and answered by the craftsmen
        // asked about it (UrgentDispatchPolicy); it is withdrawn through the booking's own cancel.
        Route::post('urgent', StoreUrgentRequestController::class)->middleware(EnsurePhoneIsConfirmed::class)->name('urgent.store');
        Route::get('urgent/{booking}', ShowUrgentRequestController::class)->name('urgent.show');
        Route::post('urgent/{booking}/offer', OfferOnUrgentRequestController::class)->middleware(EnsurePhoneIsConfirmed::class)->name('urgent.offer');
        Route::post('urgent/{booking}/decline', DeclineUrgentRequestController::class)->name('urgent.decline');
        Route::post('urgent/{booking}/accept/{provider}', AcceptUrgentOfferController::class)->name('urgent.accept');

        // Reports: what the caller can see and is not their own (ReportContent answers 404 otherwise).
        Route::post('reports', StoreReportController::class)->middleware(EnsurePhoneIsConfirmed::class)->name('reports.store');
        Route::get('me/reports', ListOwnReportsController::class)->name('me.reports');

        // Blocks are the caller's own; the blocked account is never told.
        Route::get('me/blocks', ListBlockedUsersController::class)->name('me.blocks');
        Route::post('blocks/{user}', BlockUserController::class)->whereUuid('user')->name('blocks.store');
        Route::delete('blocks/{user}', UnblockUserController::class)->whereUuid('user')->name('blocks.destroy');

        // Favorites are the caller's own.
        Route::get('me/favorites', ListFavoritesController::class)->name('me.favorites');
        Route::put('favorites/{type}/{id}', AddFavoriteController::class)->name('favorites.store');
        Route::delete('favorites/{type}/{id}', RemoveFavoriteController::class)->name('favorites.destroy');
    });
});
