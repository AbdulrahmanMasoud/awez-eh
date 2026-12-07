<?php

declare(strict_types=1);

use App\Domains\Bookings\Settings\UrgentSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Services\Actions\EndStaleAvailability;
use App\Domains\Services\Jobs\EndStaleAvailabilities;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\UrgentScene;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 20:00:00', 'UTC'));
    $this->provider = Provider::factory()->published()->verified()->withTrade()->create();
    $this->actingAs($this->provider->user, 'sanctum');
    $this->on = ['available' => true, 'lat' => 30.3712, 'lng' => 30.5091];
});

it('turns craftsman mode on with where the craftsman is now, for 8 hours', function (): void {
    $this->putJson('/api/v1/me/provider/availability', $this->on)
        ->assertOk()
        ->assertJsonPath('data.is_available', true)
        ->assertJsonPath('data.availability', ['available' => true, 'until' => '2026-12-14T04:00:00Z']);

    $provider = $this->provider->refresh();

    expect($provider->is_available)->toBeTrue()
        ->and($provider->current_location?->latitude)->toBe(30.3712)
        ->and($provider->current_location?->longitude)->toBe(30.5091)
        ->and($provider->current_location_at?->toIso8601ZuluString())->toBe('2026-12-13T20:00:00Z')
        ->and($provider->available_since?->toIso8601ZuluString())->toBe('2026-12-13T20:00:00Z');
});

it('keeps where the craftsman is now apart from the profile, and shows it to nobody', function (): void {
    $base = $this->provider->location;
    $this->putJson('/api/v1/me/provider/availability', $this->on)->assertOk();

    expect($this->provider->refresh()->location?->latitude)->toBe($base?->latitude);

    $own = $this->getJson('/api/v1/me/provider')->assertOk();
    $public = $this->getJson("/api/v1/providers/{$this->provider->id}")->assertOk()->assertJsonPath('data.is_available', true);

    foreach ([$own, $public] as $response) {
        expect($response->getContent())->not->toContain('current_location')->not->toContain('30.3712');
    }

    expect($public->json('data'))->not->toHaveKey('availability');
});

it('renews availability and moves the pin when sent again', function (): void {
    $this->putJson('/api/v1/me/provider/availability', $this->on)->assertOk();

    $this->travel(5)->hours();
    $this->putJson('/api/v1/me/provider/availability', ['available' => true, 'lat' => 30.38, 'lng' => 30.51])
        ->assertOk()
        ->assertJsonPath('data.availability.until', '2026-12-14T09:00:00Z');

    expect($this->provider->refresh()->current_location?->latitude)->toBe(30.38);
});

it('turns it off and forgets where the craftsman was', function (): void {
    $this->putJson('/api/v1/me/provider/availability', $this->on)->assertOk();

    $this->putJson('/api/v1/me/provider/availability', ['available' => false])
        ->assertOk()
        ->assertJsonPath('data.is_available', false)
        ->assertJsonPath('data.availability', ['available' => false, 'until' => null]);

    $provider = $this->provider->refresh();

    expect($provider->is_available)->toBeFalse()
        ->and($provider->current_location)->toBeNull()
        ->and($provider->current_location_at)->toBeNull()
        ->and($provider->available_since)->toBeNull();
});

it('needs a pin to be available', function (): void {
    $this->putJson('/api/v1/me/provider/availability', ['available' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lat', 'lng']);
    $this->putJson('/api/v1/me/provider/availability', [])->assertUnprocessable()->assertJsonValidationErrors(['available']);

    expect($this->provider->refresh()->is_available)->toBeFalse();
});

it('refuses a profile that is not published', function (): void {
    $draft = Provider::factory()->verified()->create();
    $this->actingAs($draft->user, 'sanctum');

    $this->putJson('/api/v1/me/provider/availability', $this->on)
        ->assertConflict()
        ->assertJsonPath('code', 'cannot_be_available')
        ->assertJsonPath('errors.reason', 'not_published');
});

it('refuses a craftsman who is not verified while the setting asks for it', function (): void {
    $unverified = Provider::factory()->published()->create();
    $this->actingAs($unverified->user, 'sanctum');

    $this->putJson('/api/v1/me/provider/availability', $this->on)
        ->assertConflict()
        ->assertJsonPath('errors.reason', 'not_verified');

    $settings = resolve(UrgentSettings::class);
    $settings->require_verified = false;
    $settings->save();

    $this->putJson('/api/v1/me/provider/availability', $this->on)->assertOk()->assertJsonPath('data.is_available', true);
});

it('refuses an account with no confirmed number', function (): void {
    $noPhone = Provider::factory()->published()->verified()->create(['user_id' => User::factory()->create(['phone' => null, 'phone_verified_at' => null])]);
    $this->actingAs($noPhone->user, 'sanctum');

    $this->putJson('/api/v1/me/provider/availability', $this->on)->assertForbidden()->assertJsonPath('code', 'phone_required');
});

it('answers not found to an account with no profile, and needs a token', function (): void {
    $this->actingAs(User::factory()->withPhone()->create(), 'sanctum');
    $this->putJson('/api/v1/me/provider/availability', $this->on)->assertNotFound();
    $this->getJson('/api/v1/me/provider/urgent')->assertNotFound();
    $this->getJson('/api/v1/me/provider/urgent-stats')->assertNotFound();

    app('auth')->forgetGuards();
    $this->app['auth']->guard('sanctum')->forgetUser();
});

it('turns availability off by itself 8 hours after it was last renewed, and says so once', function (): void {
    $this->putJson('/api/v1/me/provider/availability', $this->on)->assertOk();
    $renewed = UrgentScene::craftsman(Trade::factory()->create(), 500);

    $this->travel(7)->hours();
    $this->travel(59)->minutes();
    expect(resolve(EndStaleAvailability::class)->handle())->toBe(0);

    // The other one renews just before the hours pass.
    $renewed->forceFill(['available_since' => CarbonImmutable::now()])->save();

    $this->travel(1)->minutes();
    EndStaleAvailabilities::dispatchSync();

    expect($this->provider->refresh()->is_available)->toBeFalse()
        ->and($this->provider->current_location)->toBeNull()
        ->and($renewed->refresh()->is_available)->toBeTrue()
        ->and(UrgentScene::told($this->provider->user))->toBe(['provider_availability_ended'])
        ->and(UrgentScene::told($renewed->user))->toBe([]);

    $notice = $this->provider->user->notifications()->sole();

    expect($notice->data)->toMatchArray(['group' => 'bookings', 'route' => '/me/provider', 'subject_id' => $this->provider->id])
        ->and($notice->data['body'])->toContain('8');

    // Run again, it finds nobody.
    expect(resolve(EndStaleAvailability::class)->handle())->toBe(0)
        ->and($this->provider->user->notifications()->count())->toBe(1);
});

it('reads the hours from the settings', function (): void {
    $settings = resolve(UrgentSettings::class);
    $settings->availability_hours = 2;
    $settings->save();

    $this->putJson('/api/v1/me/provider/availability', $this->on)->assertOk()->assertJsonPath('data.availability.until', '2026-12-13T22:00:00Z');

    $this->travel(2)->hours();

    expect(resolve(EndStaleAvailability::class)->handle())->toBe(1);
});

it('stops a profile that leaves the public from being available', function (string $action): void {
    $this->putJson('/api/v1/me/provider/availability', $this->on)->assertOk();

    $this->postJson("/api/v1/me/provider/{$action}")->assertOk();

    expect($this->provider->refresh()->is_available)->toBeFalse()
        ->and($this->provider->current_location)->toBeNull();
})->with(['pause', 'archive']);

it('never lets a row say available without a place and a time (the CHECK on the table)', function (): void {
    expect(fn () => DB::table('providers')->where('id', $this->provider->id)->update(['is_available' => true]))
        ->toThrow(QueryException::class);
});
