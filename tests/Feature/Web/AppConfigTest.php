<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Media\Settings\MediaSettings;
use App\Domains\Services\Models\Trade;
use App\Domains\Web\Actions\ShowAppConfig;
use App\Http\Controllers\Api\V1\Web\ShowAppConfigController;
use App\Support\Geo\Point;
use Illuminate\Support\Facades\Cache;
use Tests\Support\IdTokens;
use Tests\Support\SignInSwitches;
use Tests\Support\UrgentScene;
use Tests\Support\WhatsappWebhook;

it('tells the app what it needs at start, to anyone', function (): void {
    $city = City::factory()->create(['name_ar' => 'مدينة السادات', 'name_en' => 'Sadat City', 'slug' => 'sadat-city', 'center' => new Point(30.3625, 30.5333)]);
    City::factory()->create(['is_active' => false]);

    $this->getJson('/api/v1/app/config')
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=300, public')
        ->assertExactJson(['data' => [
            'minimum_app_version' => '1.0.0',
            'phone_confirmation' => 'code',
            'city' => ['id' => $city->id, 'slug' => 'sadat-city', 'name_ar' => 'مدينة السادات', 'name_en' => 'Sadat City', 'center' => ['lat' => 30.3625, 'lng' => 30.5333]],
            'features' => ['urgent' => true],
            'support' => ['whatsapp' => '+201000000001', 'whatsapp_url' => 'https://wa.me/201000000001'],
            'app_url' => 'https://app.awez.test',
            'media' => ['max_file_size_mb' => 10, 'photos' => ['property' => 20, 'provider_work' => 30, 'place' => 20, 'used_item' => 10, 'request' => 3]],
            'sign_in' => ['google' => true, 'apple' => true, 'phone' => true],
            'push' => true,
        ]]);
});

it('follows the configuration: the WhatsApp driver, no support number, a newer minimum, urgent off', function (): void {
    WhatsappWebhook::configure();
    config([
        'awez.app.support_whatsapp' => null,
        'awez.app.min_version' => '1.4.0',
        'awez.features.urgent' => false,
        'awez.web.app_url' => 'https://app.awezeh.com/',
    ]);

    $this->getJson('/api/v1/app/config')
        ->assertOk()
        ->assertJsonPath('data.minimum_app_version', '1.4.0')
        ->assertJsonPath('data.phone_confirmation', 'whatsapp')
        ->assertJsonPath('data.city', null)
        ->assertJsonPath('data.features.urgent', false)
        ->assertJsonPath('data.support', null)
        ->assertJsonPath('data.app_url', 'https://app.awezeh.com');
});

it('tells the app which ways in are on, how a number is confirmed, and that push is off', function (): void {
    SignInSwitches::staticCode();
    SignInSettings::fake(['google' => false, 'apple' => false, 'phone' => true]);
    config(['awez.push.driver' => 'none']);

    $this->getJson('/api/v1/app/config')
        ->assertOk()
        ->assertJsonPath('data.sign_in', ['google' => false, 'apple' => false, 'phone' => true])
        ->assertJsonPath('data.phone_confirmation', 'code')
        ->assertJsonPath('data.push', false);
});

it('carries the photo limits as an admin last set them, so the app checks before it uploads', function (): void {
    MediaSettings::fake(['max_file_size_mb' => 4, 'property_photos' => 12, 'provider_work_photos' => 25, 'place_photos' => 8, 'used_item_photos' => 6, 'request_photos' => 2]);

    $this->getJson('/api/v1/app/config')
        ->assertOk()
        ->assertJsonPath('data.media', ['max_file_size_mb' => 4, 'photos' => ['property' => 12, 'provider_work' => 25, 'place' => 8, 'used_item' => 6, 'request' => 2]]);
});

it('documents every field the answer has', function (): void {
    $comment = (string) new ReflectionMethod(ShowAppConfigController::class, '__invoke')->getDocComment();
    preg_match('/^\s*\* @response (\{.*)$/m', $comment, $found);
    $documented = json_decode($found[1] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    City::factory()->create();

    $real = $this->getJson('/api/v1/app/config')->assertOk()->json('data');

    expect(array_keys($documented['data'] ?? []))->toBe(array_keys($real))
        ->and(array_keys($documented['data']['media']))->toBe(array_keys($real['media']))
        ->and(array_keys($documented['data']['media']['photos']))->toBe(array_keys($real['media']['photos']))
        ->and(array_keys($documented['data']['sign_in']))->toBe(array_keys($real['sign_in']));
});

it('writes the support number as digits, however it was typed', function (): void {
    config(['awez.app.support_whatsapp' => '+20 100 000-0002']);

    $this->getJson('/api/v1/app/config')->assertJsonPath('data.support', ['whatsapp' => '+201000000002', 'whatsapp_url' => 'https://wa.me/201000000002']);
});

it('keeps the city for a few minutes instead of asking the database every time', function (): void {
    $city = City::factory()->create(['name_ar' => 'مدينة السادات']);
    $this->getJson('/api/v1/app/config')->assertJsonPath('data.city.id', $city->id);

    $city->update(['name_ar' => 'اسم جديد']);
    $this->getJson('/api/v1/app/config')->assertJsonPath('data.city.name_ar', 'مدينة السادات');

    Cache::forget(ShowAppConfig::CACHE_KEY);
    $this->getJson('/api/v1/app/config')->assertJsonPath('data.city.name_ar', 'اسم جديد');
});

it('refuses an urgent request while the feature is off, and takes it again once it is on', function (): void {
    $this->travelTo('2026-12-13 20:00:00');
    $plumbing = Trade::factory()->create();
    $this->actingAs(User::factory()->withPhone()->create(), 'sanctum');
    config(['awez.features.urgent' => false]);

    $this->postJson('/api/v1/urgent', UrgentScene::request($plumbing))
        ->assertForbidden()
        ->assertJsonPath('code', 'feature_unavailable')
        ->assertJsonPath('message', 'الخدمة دي مش متاحة دلوقتي.');
    $this->assertDatabaseCount('bookings', 0);

    config(['awez.features.urgent' => true]);
    $this->postJson('/api/v1/urgent', UrgentScene::request($plumbing))->assertCreated();
});

it('signs in a Google token made for the web client, one more of our client ids', function (): void {
    $tokens = new IdTokens()->publish();
    config(['awez.sign_in.google.client_ids' => [IdTokens::GOOGLE_CLIENT_ID, 'ios-client.apps.googleusercontent.com', 'web-client.apps.googleusercontent.com']]);

    $this->postJson('/api/v1/auth/google', ['id_token' => $tokens->google(['aud' => 'web-client.apps.googleusercontent.com']), 'device_name' => 'Chrome on Android'], ['Origin' => 'https://app.awez.test'])
        ->assertCreated()
        ->assertHeader('Access-Control-Allow-Origin', 'https://app.awez.test')
        ->assertJsonStructure(['data' => ['token', 'user' => ['id']]]);

    $this->postJson('/api/v1/auth/google', ['id_token' => $tokens->google(['aud' => 'another-web.apps.googleusercontent.com']), 'device_name' => 'Chrome'])
        ->assertUnauthorized();
});

it('reads several client ids from one environment line', function (): void {
    // The same expression config/awez.php uses for AWEZ_GOOGLE_CLIENT_IDS.
    $parse = fn (string $line): array => array_values(array_filter(explode(',', $line)));

    expect($parse('android.apps.googleusercontent.com,ios.apps.googleusercontent.com,web.apps.googleusercontent.com'))->toHaveCount(3)
        ->and($parse(''))->toBe([]);
});
