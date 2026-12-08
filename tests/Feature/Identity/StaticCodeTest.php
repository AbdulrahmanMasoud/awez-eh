<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Jobs\EndStaticCode;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Settings\SignInSettings;
use App\Domains\Identity\Support\AccessLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\SignInSwitches;

beforeEach(function (): void {
    Date::setTestNow('2026-12-15 18:00:00');
});

it('signs in a number on the allow-list with the code the owner set', function (): void {
    SignInSwitches::staticCode();

    $this->postJson('/api/v1/auth/phone/start', ['phone' => '01011111111'])
        ->assertCreated()
        ->assertExactJson(['data' => ['method' => 'code', 'length' => 6, 'expires_at' => '2026-12-15T18:10:00Z']]);

    $response = $this->postJson('/api/v1/auth/phone/verify', ['phone' => '01011111111', 'code' => SignInSwitches::STATIC_CODE, 'device_name' => 'iPhone'])
        ->assertCreated();

    $verification = PhoneVerification::query()->sole();

    expect($response->json('data.user.phone'))->toBe(SignInSwitches::TEAM_NUMBER)
        ->and($verification->driver)->toBe(PhoneVerificationDriver::StaticCode)
        ->and($verification->code_hash)->toBeNull()
        ->and($verification->confirmed_at)->not->toBeNull();
});

it('refuses a number outside the allow-list, before any code is asked', function (): void {
    SignInSwitches::staticCode();

    $this->postJson('/api/v1/auth/phone/start', ['phone' => '01022222222'])
        ->assertForbidden()
        ->assertJsonPath('code', 'phone_not_allowed');

    $this->postJson('/api/v1/auth/phone/verify', ['phone' => '01022222222', 'code' => SignInSwitches::STATIC_CODE, 'device_name' => 'iPhone'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'verification_code_expired');

    expect(User::query()->count())->toBe(0)
        ->and(PhoneVerification::query()->count())->toBe(0);
});

it('lets any number in only when the owner chose it', function (): void {
    SignInSwitches::staticCode(numbers: [], anyNumber: true);

    $this->postJson('/api/v1/auth/phone/start', ['phone' => '01022222222'])->assertCreated();
    $this->postJson('/api/v1/auth/phone/verify', ['phone' => '01022222222', 'code' => SignInSwitches::STATIC_CODE, 'device_name' => 'iPhone'])->assertCreated();
});

it('counts a wrong code as an attempt', function (): void {
    SignInSwitches::staticCode();

    $this->postJson('/api/v1/auth/phone/start', ['phone' => '01011111111'])->assertCreated();
    $this->postJson('/api/v1/auth/phone/verify', ['phone' => '01011111111', 'code' => '111111', 'device_name' => 'iPhone'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'verification_code_invalid');

    expect(PhoneVerification::query()->sole()->attempts)->toBe(1);
});

it('refuses after its end date, even before the job has run', function (): void {
    SignInSwitches::staticCode(until: CarbonImmutable::parse('2026-12-15 18:05:00'));

    $this->postJson('/api/v1/auth/phone/start', ['phone' => '01011111111'])->assertCreated();
    $this->travelTo('2026-12-15 18:06:00');

    $this->postJson('/api/v1/auth/phone/verify', ['phone' => '01011111111', 'code' => SignInSwitches::STATIC_CODE, 'device_name' => 'iPhone'])
        ->assertConflict()
        ->assertJsonPath('code', 'phone_confirmation_unavailable');
    $this->postJson('/api/v1/auth/phone/start', ['phone' => '01011111111'])
        ->assertConflict()
        ->assertJsonPath('code', 'phone_confirmation_unavailable');
});

it('refuses while no code is set', function (): void {
    config(['awez.phone_verification.driver' => 'settings']);
    SignInSettings::fake(['confirmation' => 'static_code', 'static_code_hash' => null, 'static_code_until' => null]);

    $this->postJson('/api/v1/auth/phone/start', ['phone' => '01011111111'])
        ->assertConflict()
        ->assertJsonPath('code', 'phone_confirmation_unavailable');
});

it('turns itself off at its end date, once, logged', function (): void {
    SignInSwitches::staticCode(until: CarbonImmutable::parse('2026-12-16 09:00:00'));

    EndStaticCode::dispatchSync();
    expect(resolve(SignInSettings::class)->static_code_hash)->not->toBeNull();

    $this->travelTo('2026-12-16 09:01:00');
    EndStaticCode::dispatchSync();
    EndStaticCode::dispatchSync();

    $settings = resolve(SignInSettings::class);
    $entry = Activity::query()->where('event', AccessLog::STATIC_CODE_ENDED)->sole();

    expect($settings->static_code_hash)->toBeNull()
        ->and($settings->static_code_until)->toBeNull()
        ->and($entry->causer)->toBeNull()
        ->and($entry->log_name)->toBe(AccessLog::NAME);
});

it('logs every sign-in through it, with the number masked and never the code', function (): void {
    SignInSwitches::staticCode();

    $this->postJson('/api/v1/auth/phone/start', ['phone' => '01011111111']);
    $this->postJson('/api/v1/auth/phone/verify', ['phone' => '01011111111', 'code' => SignInSwitches::STATIC_CODE, 'device_name' => 'iPhone'])->assertCreated();

    $entry = Activity::query()->where('event', AccessLog::STATIC_CODE_SIGN_IN)->sole();
    $stored = json_encode($entry->toArray(), JSON_THROW_ON_ERROR);

    expect($entry->log_name)->toBe(AccessLog::NAME)
        ->and($entry->causer?->is(User::query()->sole()))->toBeTrue()
        ->and($entry->properties->get('phone'))->toContain('***')
        ->and($stored)->not->toContain('1011111111')
        ->and($stored)->not->toContain(SignInSwitches::STATIC_CODE);
});

it('confirms the number of a signed-in account the same way, logged', function (): void {
    SignInSwitches::staticCode();
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/me/phone', ['phone' => '01011111111'])->assertCreated()->assertJsonPath('data.method', 'code');
    $this->postJson('/api/v1/me/phone/confirm', ['code' => SignInSwitches::STATIC_CODE])->assertOk();

    expect($user->refresh()->phone?->e164())->toBe(SignInSwitches::TEAM_NUMBER)
        ->and(Activity::query()->where('event', AccessLog::STATIC_CODE_CONFIRMATION)->count())->toBe(1);
});

it('keeps a confirmation outside the allow-list out too', function (): void {
    SignInSwitches::staticCode();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/me/phone', ['phone' => '01022222222'])->assertForbidden()->assertJsonPath('code', 'phone_not_allowed');
});
