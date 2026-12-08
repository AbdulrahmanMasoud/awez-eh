<?php

declare(strict_types=1);

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Services\Models\Provider;
use App\Http\Controllers\Api\V1\Favorites\ListFavoritesController;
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
use App\Http\Controllers\Api\V1\Search\SearchEverythingController;
use App\Http\Controllers\Api\V1\Services\ListProvidersController;
use App\Http\Controllers\Api\V1\Services\ShowProviderController;
use Brick\Money\Money;
use Database\Factories\Support\SadatCity;

/*
 * The clients generate their types from the documented examples (the OpenAPI file), so a field
 * an answer carries and its example lacks does not exist for them. These tests hold the
 * examples of the browsing endpoints to what the resources answer.
 */

/**
 * The first documented 200 answer of a controller.
 *
 * @param  class-string  $controller
 * @return array<string, mixed>
 */
function documentedAnswer(string $controller): array
{
    $comment = (string) new ReflectionMethod($controller, '__invoke')->getDocComment();

    expect(preg_match('/^\s*\* @response (\{.*)$/m', $comment, $found))->toBe(1);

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
