<?php

declare(strict_types=1);

use App\Domains\Bookings\Enums\BookingActor;
use App\Domains\Bookings\Enums\BookingEventKind;
use App\Domains\Bookings\Enums\BookingStatus;
use App\Domains\Bookings\Models\Booking;
use App\Domains\Bookings\Models\BookingEvent;
use App\Domains\Bookings\Models\UrgentDispatch;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Media\Models\Media;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Services\Models\Provider;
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
use App\Http\Controllers\Api\V1\Favorites\ListFavoritesController;
use App\Http\Controllers\Api\V1\Identity\ConfirmPhoneController;
use App\Http\Controllers\Api\V1\Identity\DeleteAvatarController;
use App\Http\Controllers\Api\V1\Identity\ShowAccountController;
use App\Http\Controllers\Api\V1\Identity\SignInWithAppleController;
use App\Http\Controllers\Api\V1\Identity\SignInWithGoogleController;
use App\Http\Controllers\Api\V1\Identity\UpdateAccountController;
use App\Http\Controllers\Api\V1\Identity\UpdateAvatarController;
use App\Http\Controllers\Api\V1\Marketplace\ListUsedItemsController;
use App\Http\Controllers\Api\V1\Marketplace\ShowUsedItemController;
use App\Http\Controllers\Api\V1\Places\ListPlacesController;
use App\Http\Controllers\Api\V1\Places\ShowPlaceController;
use App\Http\Controllers\Api\V1\RealEstate\ListPropertiesController;
use App\Http\Controllers\Api\V1\RealEstate\ShowPropertyController;
use App\Http\Controllers\Api\V1\Requests\ListOpenRequestsController;
use App\Http\Controllers\Api\V1\Requests\ListOwnRequestsController;
use App\Http\Controllers\Api\V1\Requests\ListRepliedRequestsController;
use App\Http\Controllers\Api\V1\Requests\ListRequestsForMeController;
use App\Http\Controllers\Api\V1\Requests\ShowRequestController;
use App\Http\Controllers\Api\V1\Requests\UpdateReplyController;
use App\Http\Controllers\Api\V1\Reviews\ListProviderReviewsController;
use App\Http\Controllers\Api\V1\Reviews\ReplyToReviewController;
use App\Http\Controllers\Api\V1\Reviews\StoreReviewController;
use App\Http\Controllers\Api\V1\Reviews\UpdateReviewController;
use App\Http\Controllers\Api\V1\Search\SearchEverythingController;
use App\Http\Controllers\Api\V1\Services\ListProvidersController;
use App\Http\Controllers\Api\V1\Services\SetOwnProviderAvailabilityController;
use App\Http\Controllers\Api\V1\Services\ShowOwnProviderController;
use App\Http\Controllers\Api\V1\Services\ShowProviderController;
use App\Http\Controllers\Api\V1\Services\StoreProviderController;
use App\Http\Controllers\Api\V1\Services\UpdateProviderController;
use Brick\Money\Money;
use Database\Factories\Support\SadatCity;
use Tests\Support\IdTokens;

/*
 * The clients generate their types from the documented examples (the OpenAPI file), so a field
 * an answer carries and its example lacks does not exist for them. These tests hold the
 * examples to what the resources answer.
 */

/**
 * The first documented success answer of a controller (200, or the 201 of a store), with or without a scenario.
 *
 * @param  class-string  $controller
 * @return array<string, mixed>
 */
function documentedAnswer(string $controller): array
{
    $comment = (string) new ReflectionMethod($controller, '__invoke')->getDocComment();

    expect(preg_match('/^\s*\* @response (?:20\d )?(?:scenario="[^"]*" )?(\{.*)$/m', $comment, $found))->toBe(1);

    return json_decode($found[1], true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The names an answer has and its example lacks, through nested objects and the first row of lists.
 *
 * @return list<string>
 */
function undocumented(mixed $real, mixed $documented, string $path = ''): array
{
    // An example that shows `null` where the answer can hold an object types it as a string.
    if (is_array($real) && $real !== [] && $documented === null) {
        return ["{$path} (null)"];
    }

    // An example that shows `[]` where the answer holds rows leaves their fields unknown.
    if (is_array($real) && array_is_list($real) && $real !== [] && $documented === []) {
        return ["{$path} (empty)"];
    }

    // An example that shows `null` or a string where the answer holds a number types it as a string.
    if ((is_int($real) || is_float($real)) && ! is_int($documented) && ! is_float($documented)) {
        return ["{$path} (not a number)"];
    }

    if (! is_array($real) || ! is_array($documented) || $real === [] || $documented === []) {
        return [];
    }

    if (array_is_list($real) || array_is_list($documented)) {
        return array_is_list($real) && array_is_list($documented) ? undocumented($real[0], $documented[0], "{$path}[]") : [];
    }

    $missing = [];

    foreach ($real as $name => $value) {
        if (! array_key_exists($name, $documented)) {
            $missing[] = "{$path}.{$name}";

            continue;
        }

        $missing = [...$missing, ...undocumented($value, $documented[$name], "{$path}.{$name}")];
    }

    return $missing;
}

/**
 * A list's first row, or the answer itself.
 */
function firstRow(mixed $answer): mixed
{
    return is_array($answer) && array_is_list($answer) ? ($answer[0] ?? null) : $answer;
}

/**
 * What each example lacks of one real answer: a list is compared by its first row.
 *
 * @param  list<class-string>  $controllers
 * @return array<string, list<string>>
 */
function undocumentedIn(mixed $real, array $controllers): array
{
    $missing = [];

    foreach ($controllers as $controller) {
        $documented = documentedAnswer($controller)['data'];
        $missing[class_basename($controller)] = undocumented(firstRow($real), firstRow($documented));
    }

    return array_filter($missing);
}

it('documents every field of a list row and of a page', function (string $list, string $show, string $path): void {
    $made = match ($path) {
        'properties' => Property::factory()->published()->create(),
        'providers' => Provider::factory()->published()->withTrade()->create(),
        'places' => Place::factory()->published()->create(),
        'used-items' => UsedItem::factory()->published()->create(),
    };
    $id = $made->getKey();

    $row = $this->getJson("/api/v1/{$path}")->assertOk()->json('data.0');
    $page = $this->getJson("/api/v1/{$path}/{$id}")->assertOk()->json('data');

    expect($row)->toBeArray()
        ->and(undocumented($row, documentedAnswer($list)['data'][0]))->toBe([])
        ->and(undocumented($page, documentedAnswer($show)['data']))->toBe([]);
})->with([
    'properties' => [ListPropertiesController::class, ShowPropertyController::class, 'properties'],
    'craftsmen' => [ListProvidersController::class, ShowProviderController::class, 'providers'],
    'places' => [ListPlacesController::class, ShowPlaceController::class, 'places'],
    'used items' => [ListUsedItemsController::class, ShowUsedItemController::class, 'used-items'],
]);

it('documents every field of the requests and their replies, objects as objects', function (): void {
    $owner = User::factory()->withPhone()->create();
    $replier = User::factory()->withPhone()->create();
    Provider::factory()->published()->withTrade()->for($replier)->create();
    Place::factory()->published()->for($replier)->create();
    $district = District::factory()->create();
    $filled = [
        'budget' => Money::of(500, 'EGP'),
        'district_id' => $district->id,
        'location' => SadatCity::randomPoint(fake()),
    ];
    $asked = ServiceRequest::factory()->for($owner)->create(['area' => RequestArea::Services, ...$filled]);
    $reply = RequestReply::factory()->for($asked, 'request')->for($replier)->create(['offered_price' => Money::of(350, 'EGP')]);
    RequestMatch::factory()->for($asked, 'request')->for($replier)->create();
    $feed = ServiceRequest::factory()->for($owner)->create(['area' => RequestArea::Marketplace, ...$filled]);
    RequestReply::factory()->for($feed, 'request')->for($replier)->create(['offered_price' => Money::of(200, 'EGP')]);

    $answers = [
        'own list' => [$owner, '/api/v1/me/requests', ListOwnRequestsController::class],
        'owner page' => [$owner, "/api/v1/requests/{$asked->id}", ShowRequestController::class],
        'for me' => [$replier, '/api/v1/requests/for-me', ListRequestsForMeController::class],
        'replied' => [$replier, '/api/v1/me/request-replies', ListRepliedRequestsController::class],
        'reader page' => [$replier, "/api/v1/requests/{$asked->id}", ShowRequestController::class],
        'open feed' => [$replier, '/api/v1/requests/open', ListOpenRequestsController::class],
    ];

    $missing = [];

    foreach ($answers as $name => [$viewer, $url, $controller]) {
        $real = $this->actingAs($viewer, 'sanctum')->getJson($url)->assertOk()->json('data');
        $documented = documentedAnswer($controller)['data'];
        [$real, $documented] = array_is_list($real) ? [$real[0], $documented[0]] : [$real, $documented];
        $missing[$name] = undocumented($real, $documented);
    }

    $edited = $this->actingAs($replier, 'sanctum')
        ->patchJson("/api/v1/requests/{$asked->id}/replies/{$reply->id}", ['body' => 'أقدر أجيلك بكرة الصبح.', 'offered_price' => '300'])
        ->assertOk()->json('data');
    $missing['edited reply'] = undocumented($edited, documentedAnswer(UpdateReplyController::class)['data']);

    expect(array_filter($missing))->toBe([]);
});

it('documents every field of the bookings and the reviews, objects as objects', function (): void {
    $resident = User::factory()->withPhone()->create();
    $craftsman = Provider::factory()->published()->withTrade()->for(User::factory()->withPhone())->create();
    $visit = Booking::factory()->of($craftsman)->for($resident, 'resident')->inStatus(BookingStatus::Completed)->create([
        'note' => 'تسريب في حوض المطبخ.',
        'estimated_price' => Money::of(350, 'EGP'),
        'address_note' => 'عمارة 12، الدور التالت، شقة 5',
        'location' => SadatCity::randomPoint(fake()),
    ]);
    BookingEvent::factory()->for($visit)->create();
    BookingEvent::factory()->for($visit)->create([
        'kind' => BookingEventKind::Rescheduled,
        'from_status' => BookingStatus::Requested,
        'actor_role' => BookingActor::Counterpart,
        'actor_id' => $craftsman->user_id,
        'note' => 'عندي شغل الصبح.',
        'old_scheduled_at' => $visit->scheduled_at,
        'new_scheduled_at' => $visit->scheduled_at->addHours(2),
    ]);
    $viewer = User::factory()->withPhone()->create();
    Booking::factory()->propertyViewing()->for($viewer, 'resident')->create();

    $missing = [];

    // A review is written, edited and answered for real: each answer has its own reader's fields.
    $written = $this->actingAs($resident, 'sanctum')->postJson("/api/v1/bookings/{$visit->id}/review", ['rating' => 4, 'comment' => 'شغل نضيف وفي الميعاد.'])->assertCreated()->json('data');
    $missing['written review'] = undocumentedIn($written, [StoreReviewController::class]);
    $edited = $this->actingAs($resident, 'sanctum')->patchJson("/api/v1/reviews/{$written['id']}", ['rating' => 5])->assertOk()->json('data');
    $missing['edited review'] = undocumentedIn($edited, [UpdateReviewController::class]);
    $answered = $this->actingAs($craftsman->user, 'sanctum')->postJson("/api/v1/reviews/{$written['id']}/reply", ['reply' => 'شكرًا لحضرتك.'])->assertOk()->json('data');
    $missing['answered review'] = undocumentedIn($answered, [ReplyToReviewController::class]);

    $answers = [
        // The rows of the lists, as a store answers its booking.
        'own bookings' => [$resident, '/api/v1/me/bookings', [ListOwnBookingsController::class, StoreVisitController::class]],
        'incoming bookings' => [$craftsman->user, '/api/v1/me/bookings/incoming', [ListIncomingBookingsController::class]],
        'a viewing' => [$viewer, '/api/v1/me/bookings', [StoreViewingController::class]],
        // The page, with its timeline, as every move answers it.
        'booking page' => [$resident, "/api/v1/bookings/{$visit->id}", [ShowBookingController::class, MoveBookingController::class, RescheduleBookingController::class, AcceptUrgentOfferController::class]],
        'reviews to their writer' => [$resident, "/api/v1/providers/{$craftsman->id}/reviews", [ListProviderReviewsController::class]],
        'reviews to their craftsman' => [$craftsman->user, "/api/v1/providers/{$craftsman->id}/reviews", [ListProviderReviewsController::class]],
    ];

    foreach ($answers as $name => [$reader, $url, $controllers]) {
        $missing[$name] = undocumentedIn($this->actingAs($reader, 'sanctum')->getJson($url)->assertOk()->json('data'), $controllers);
    }

    expect(array_filter($missing))->toBe([]);
});

it('documents every field of an urgent request and of the craftsman\'s side of it', function (): void {
    $resident = User::factory()->withPhone()->create();
    $urgent = Booking::factory()->urgent()->for($resident, 'resident')->create(['note' => 'ماسورة المطبخ اتكسرت.', 'address_note' => 'عمارة 12، الدور التالت، شقة 5']);
    Media::factory()->for($urgent, 'model')->create(['collection_name' => Booking::PHOTOS]);
    $offering = Provider::factory()->published()->for(User::factory()->withPhone())->create();
    Media::factory()->for($offering, 'model')->create(['collection_name' => Provider::AVATAR]);
    UrgentDispatch::factory()->for($urgent)->for($offering)->offer(25, 30_000)->create();

    $answers = [
        'request' => [$resident, "/api/v1/urgent/{$urgent->id}", [ShowUrgentRequestController::class, StoreUrgentRequestController::class]],
        'jobs' => [$offering->user, '/api/v1/me/provider/urgent', [ListUrgentJobsController::class, OfferOnUrgentRequestController::class, DeclineUrgentRequestController::class]],
        'stats' => [$offering->user, '/api/v1/me/provider/urgent-stats', [ShowUrgentStatsController::class]],
    ];

    $missing = [];

    foreach ($answers as $name => [$reader, $url, $controllers]) {
        $missing[$name] = undocumentedIn($this->actingAs($reader, 'sanctum')->getJson($url)->assertOk()->json('data'), $controllers);
    }

    expect(array_filter($missing))->toBe([]);
});

it('documents the craftsman\'s own profile with its photos', function (): void {
    $craftsman = Provider::factory()->published()->verified()->withTrade()->for(User::factory()->withPhone())->create();
    Media::factory()->for($craftsman, 'model')->create(['collection_name' => Provider::AVATAR]);
    Media::factory()->for($craftsman, 'model')->create(['collection_name' => Provider::WORK]);
    $this->actingAs($craftsman->user, 'sanctum');

    $own = $this->getJson('/api/v1/me/provider')->assertOk()->json('data');
    $available = $this->putJson('/api/v1/me/provider/availability', ['available' => true, 'lat' => 30.3712, 'lng' => 30.5091])->assertOk()->json('data');

    expect(undocumentedIn($own, [ShowOwnProviderController::class, StoreProviderController::class, UpdateProviderController::class]))->toBe([])
        ->and(undocumentedIn($available, [SetOwnProviderAvailabilityController::class]))->toBe([]);
});

it('documents the rows of the search groups and of the favorites as their own lists do', function (): void {
    $search = documentedAnswer(SearchEverythingController::class)['data'];
    $favorite = documentedAnswer(ListFavoritesController::class)['data'][0];
    $lists = [
        'properties' => documentedAnswer(ListPropertiesController::class)['data'][0],
        'providers' => documentedAnswer(ListProvidersController::class)['data'][0],
        'places' => documentedAnswer(ListPlacesController::class)['data'][0],
        'used_items' => documentedAnswer(ListUsedItemsController::class)['data'][0],
    ];

    foreach ($lists as $group => $row) {
        // `distance_m` belongs to the `nearest` order of a list only.
        unset($row['distance_m']);

        expect($search[$group]['items'])->not->toBeEmpty()
            ->and(undocumented($row, $search[$group]['items'][0]))->toBe([], $group);
    }

    expect(undocumented(array_diff_key($lists['properties'], ['distance_m' => 0]), $favorite['item']))->toBe([]);
});

it('documents every field of the account, as each endpoint that answers it does', function (): void {
    $account = User::factory()->withPhone()->create();
    Media::factory()->for($account, 'model')->create(['collection_name' => User::AVATAR]);

    $real = $this->actingAs($account, 'sanctum')->getJson('/api/v1/me')->assertOk()->json('data');

    expect(undocumentedIn($real, [
        ShowAccountController::class,
        UpdateAccountController::class,
        ConfirmPhoneController::class,
        UpdateAvatarController::class,
        DeleteAvatarController::class,
    ]))->toBe([]);
});

it('documents every field of a sign-in and of the account it carries', function (): void {
    $tokens = new IdTokens()->publish();

    $signedIn = $this->postJson('/api/v1/auth/google', ['id_token' => $tokens->google(), 'device_name' => 'Pixel 8'])->assertCreated()->json('data');

    expect(undocumentedIn($signedIn, [SignInWithGoogleController::class, SignInWithAppleController::class]))->toBe([]);
});
