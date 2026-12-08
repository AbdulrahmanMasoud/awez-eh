<?php

declare(strict_types=1);

use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Models\Provider;
use App\Http\Controllers\Api\V1\Favorites\ListFavoritesController;
use App\Http\Controllers\Api\V1\Marketplace\ListUsedItemsController;
use App\Http\Controllers\Api\V1\Marketplace\ShowUsedItemController;
use App\Http\Controllers\Api\V1\Places\ListPlacesController;
use App\Http\Controllers\Api\V1\Places\ShowPlaceController;
use App\Http\Controllers\Api\V1\RealEstate\ListPropertiesController;
use App\Http\Controllers\Api\V1\RealEstate\ShowPropertyController;
use App\Http\Controllers\Api\V1\Search\SearchEverythingController;
use App\Http\Controllers\Api\V1\Services\ListProvidersController;
use App\Http\Controllers\Api\V1\Services\ShowProviderController;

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
