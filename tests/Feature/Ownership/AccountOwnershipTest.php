<?php

declare(strict_types=1);

use App\Domains\Identity\Models\DeviceToken;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\SocialAccount;
use App\Domains\Identity\Models\User;
use Database\Factories\PhoneVerificationFactory;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// Invariant 1 for the account endpoints: none takes a user's id, so each answers for and changes
// only the account of the token it is sent with.

beforeEach(function (): void {
    $this->alice = User::factory()->create(['name' => 'Alice']);
    $this->bob = User::factory()->create(['name' => 'Bob']);
    $this->aliceToken = $this->alice->createToken('Pixel 8')->plainTextToken;
    $this->bobToken = $this->bob->createToken('iPhone')->plainTextToken;
});

function asAccountOf(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

it('takes no user id on any account route', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/'));

    // The ids a route takes are an upload's, which PendingUploadPolicy answers 404 for anyone but
    // its uploader (tests/Feature/Media/PendingUploadsTest.php), a property's, which
    // PropertyPolicy guards (tests/Feature/RealEstate/PropertyOwnershipTest.php), and a craftsman's
    // profile's, which ProviderPolicy guards (tests/Feature/Services/ProviderOwnershipTest.php), and a
    // place's with its items and offers, which PlacePolicy guards and which are found only inside
    // their place (tests/Feature/Places/PlaceOwnershipTest.php), and a used item's, which
    // UsedItemPolicy guards (tests/Feature/Marketplace/UsedItemOwnershipTest.php), and a request's
    // and a reply's, which ServiceRequestPolicy and RequestReplyPolicy guard
    // (tests/Feature/Requests/RequestOwnershipTest.php), and a booking's with the move to make,
    // which BookingPolicy guards (tests/Feature/Bookings/BookingOwnershipTest.php). `favorites/{type}/{id}` names a public
    // item to save in the caller's own list, and `blocks/{user}` the account the caller blocks:
    // neither reads or changes another account's rows (tests/Feature/Favorites, BlocksTest).
    // `reviews/{review}` is a review the policy opens to its writer (edit) or the craftsman it is
    // about (answer) only (tests/Feature/Reviews). `auth/phone/challenges/{challenge}` is a phone
    // sign-in no account owns yet: its unguessable id was answered only to whoever started it, it
    // gives a token only once the code came from that number, and only once
    // (tests/Feature/Identity/WhatsappSignInTest.php).
    expect($routes)->not->toBeEmpty()
        ->and($routes->filter(fn (RoutingRoute $route): bool => $route->parameterNames() !== [])->map(fn (RoutingRoute $route): array => $route->parameterNames())->flatten()->unique()->sort()->values()->all())->toBe(['booking', 'challenge', 'id', 'move', 'place', 'placeItem', 'placeOffer', 'property', 'provider', 'reply', 'review', 'serviceRequest', 'type', 'upload', 'usedItem', 'user']);
});

it('answers me for the token\'s user whatever else the request names', function (): void {
    asAccountOf($this->aliceToken)->getJson('/api/v1/me?user_id='.$this->bob->id)->assertJsonPath('data.id', $this->alice->id);
    asAccountOf($this->bobToken)->getJson('/api/v1/me')->assertJsonPath('data.id', $this->bob->id);
});

it('changes only the token\'s own profile', function (): void {
    asAccountOf($this->aliceToken)->patchJson('/api/v1/me', ['name' => 'Mallory', 'id' => $this->bob->id, 'user_id' => $this->bob->id])
        ->assertOk()
        ->assertJsonPath('data.id', $this->alice->id);

    expect($this->bob->fresh()?->name)->toBe('Bob')
        ->and($this->alice->fresh()?->name)->toBe('Mallory');
});

it('cannot confirm a number with another user\'s confirmation', function (): void {
    PhoneVerification::factory()->for($this->bob)->create();

    asAccountOf($this->aliceToken)->postJson('/api/v1/me/phone/confirm', ['code' => PhoneVerificationFactory::CODE])
        ->assertJsonPath('code', 'verification_code_expired');

    expect($this->alice->fresh()?->phone)->toBeNull()
        ->and($this->bob->fresh()?->phone)->toBeNull()
        ->and(PhoneVerification::query()->sole()->attempts)->toBe(0);
});

it('cannot touch another user\'s device token', function (): void {
    asAccountOf($this->bobToken)->putJson('/api/v1/me/device-token', ['token' => 'bob-fcm', 'platform' => 'ios'])->assertSuccessful();

    asAccountOf($this->aliceToken)->putJson('/api/v1/me/device-token', ['token' => 'alice-fcm', 'platform' => 'android', 'user_id' => $this->bob->id])->assertSuccessful();
    asAccountOf($this->aliceToken)->postJson('/api/v1/auth/sign-out')->assertNoContent();

    expect(DeviceToken::query()->sole())->token->toBe('bob-fcm')->user_id->toBe($this->bob->id);
});

it('cannot delete another user\'s account', function (): void {
    asAccountOf($this->aliceToken)->deleteJson('/api/v1/me', ['user_id' => $this->bob->id])->assertNoContent();

    expect($this->bob->fresh()?->name)->toBe('Bob')
        ->and($this->bob->tokens()->count())->toBe(1);
    asAccountOf($this->bobToken)->getJson('/api/v1/me')->assertOk();
});

it('lets nobody reach an Identity row by id, not even its owner', function (string $model): void {
    $row = $model::factory()->create(['user_id' => $this->alice->id]);

    foreach (['view', 'update', 'delete'] as $ability) {
        expect(Gate::forUser($this->alice)->allows($ability, $row))->toBeFalse()
            ->and(Gate::forUser($this->bob)->allows($ability, $row))->toBeFalse();
    }
})->with([DeviceToken::class, PhoneVerification::class, SocialAccount::class]);
