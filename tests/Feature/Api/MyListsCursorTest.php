<?php

declare(strict_types=1);

use App\Domains\Favorites\Models\Favorite;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserBlock;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Models\Report;
use App\Domains\Moderation\Notifications\ReportReviewed;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
 * The signed-in resident's own lists are cursor pages of 20, as the public ones: the clients reach
 * the next page by sending `meta.next_cursor` back as `cursor`, so the docs must say they may.
 */

/**
 * Whether the OpenAPI file names `cursor` as a query parameter of the route: written in the
 * controller's docblock, or in its Form Request's queryParameters().
 */
function documentsCursor(RouteDefinition $route): bool
{
    $method = new ReflectionMethod($route->getControllerClass(), '__invoke');

    if (preg_match('/^\s*\* @queryParam cursor string /m', (string) $method->getDocComment()) === 1) {
        return true;
    }

    foreach ($method->getParameters() as $parameter) {
        $type = $parameter->getType();

        if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class) && method_exists($type->getName(), 'queryParameters')) {
            /** @var array<string, mixed> $documented */
            $documented = new ReflectionClass($type->getName())->newInstanceWithoutConstructor()->queryParameters();

            return array_key_exists('cursor', $documented);
        }
    }

    return false;
}

beforeEach(function (): void {
    $this->me = User::factory()->withPhone()->create();
});

it('reaches the next page of my list with its cursor, and documents the cursor', function (string $uri, Closure $fill): void {
    $fill($this->me);
    $this->actingAs($this->me, 'sanctum');

    $first = $this->getJson("/api/v1/{$uri}")->assertOk()->assertJsonCount(20, 'data');
    $cursor = $first->json('meta.next_cursor');
    expect($cursor)->toBeString();

    $second = $this->getJson("/api/v1/{$uri}?cursor={$cursor}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.next_cursor', null);

    // Every row once across the two pages (some rows, such as a block, have no `id`).
    $rows = array_map(json_encode(...), [...$first->json('data'), ...$second->json('data')]);

    expect(array_unique($rows))->toHaveCount(21)
        ->and(documentsCursor(Route::getRoutes()->match(request()->create("/api/v1/{$uri}"))))->toBeTrue();
})->with([
    'my properties' => ['me/properties', fn (User $me) => Property::factory()->count(21)->for($me)->create()],
    'my used items' => ['me/used-items', fn (User $me) => UsedItem::factory()->count(21)->for($me)->create()],
    'my places' => ['me/places', fn (User $me) => Place::factory()->count(21)->for($me)->create()],
    'my claims' => ['me/place-claims', fn (User $me) => PlaceClaim::factory()->count(21)->for($me)->create()],
    'my requests' => ['me/requests', fn (User $me) => ServiceRequest::factory()->count(21)->for($me)->create()],
    'requests I replied to' => ['me/request-replies', fn (User $me) => RequestReply::factory()->count(21)->for($me)->create()],
    'requests for me' => ['requests/for-me', fn (User $me) => RequestMatch::factory()->count(21)->for($me)->create()],
    'my reports' => ['me/reports', fn (User $me) => Report::factory()->count(21)->for($me)->create()],
    'accounts I blocked' => ['me/blocks', fn (User $me) => UserBlock::factory()->count(21)->state(['blocker_id' => $me->id])->create()],
    'my favorites' => ['me/favorites', fn (User $me) => Favorite::factory()->count(21)->for($me)->create()],
    'my notifications' => ['me/notifications', function (User $me): void {
        for ($number = 0; $number < 21; $number++) {
            test()->travel(1)->seconds();
            $me->notify(new ReportReviewed((string) Str::uuid7()));
        }
    }],
]);
