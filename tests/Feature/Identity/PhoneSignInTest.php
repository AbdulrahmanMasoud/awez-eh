<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\IdentityProvider;
use App\Domains\Identity\Enums\PhonePurpose;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\SignInSwitches;

beforeEach(function (): void {
    Date::setTestNow('2026-12-15 18:00:00');

    // The `log` driver writes the code here, so the test can type it back.
    $this->logs = storage_path('framework/testing/logs-'.Str::random(8));
    File::ensureDirectoryExists($this->logs);
    config(['logging.channels.phone_verification.path' => "{$this->logs}/phone-verification.log"]);
});

afterEach(function (): void {
    File::deleteDirectory($this->logs);
});

/** The code the `log` driver wrote last. */
function signInCodeFromLog(string $logs): string
{
    preg_match_all('/Phone verification code (\d{6}) for/', (string) file_get_contents("{$logs}/phone-verification.log"), $matches);

    return (string) end($matches[1]);
}

function startPhoneSignIn(string $phone = '01012345678'): TestResponse
{
    return test()->postJson('/api/v1/auth/phone/start', ['phone' => $phone]);
}

function verifyPhoneSignIn(string $code, string $phone = '01012345678', string $device = 'Pixel 8'): TestResponse
{
    return test()->postJson('/api/v1/auth/phone/verify', ['phone' => $phone, 'code' => $code, 'device_name' => $device]);
}

it('starts a sign-in that asks for the code, with no account yet', function (): void {
    startPhoneSignIn()
        ->assertCreated()
        ->assertExactJson(['data' => ['method' => 'code', 'length' => 6, 'expires_at' => '2026-12-15T18:10:00Z']]);

    $verification = PhoneVerification::query()->sole();

    expect($verification->user_id)->toBeNull()
        ->and($verification->purpose)->toBe(PhonePurpose::SignIn)
        ->and($verification->phone?->e164())->toBe('+201012345678')
        ->and(User::query()->count())->toBe(0);
});

it('creates an account with the number already confirmed and answers 201 with a token', function (): void {
    startPhoneSignIn()->assertCreated();

    $response = verifyPhoneSignIn(signInCodeFromLog($this->logs))->assertCreated();
    $user = User::query()->sole();

    expect($response->json('data.token'))->toStartWith(PersonalAccessToken::query()->sole()->getKey().'|')
        ->and($response->json('data.needs_phone'))->toBeFalse()
        ->and($response->json('data.user.phone'))->toBe('+201012345678')
        ->and($user->phone?->e164())->toBe('+201012345678')
        ->and($user->phone_verified_at?->toIso8601ZuluString())->toBe('2026-12-15T18:00:00Z')
        ->and($user->email)->toBeNull()
        ->and(PhoneVerification::query()->sole()->confirmed_at)->not->toBeNull();

    $this->withToken($response->json('data.token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
});

it('signs in the account whose confirmed number it is, Google linked or not, and answers 200', function (): void {
    $user = User::factory()->withPhone('01012345678')->create();
    $user->socialAccounts()->create(['provider' => IdentityProvider::Google, 'subject' => '1102', 'email' => 'a@example.com', 'linked_at' => Date::now()]);

    startPhoneSignIn('+201012345678')->assertCreated();
    verifyPhoneSignIn(signInCodeFromLog($this->logs))
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id);

    expect(User::query()->count())->toBe(1);
});

it('replaces a device\'s token when it signs in again under the same name', function (): void {
    startPhoneSignIn();
    verifyPhoneSignIn(signInCodeFromLog($this->logs));
    $this->travel(1)->minutes();
    startPhoneSignIn();
    verifyPhoneSignIn(signInCodeFromLog($this->logs))->assertOk();

    expect(PersonalAccessToken::query()->count())->toBe(1);
});

it('refuses a suspended account, and creates nothing', function (): void {
    User::factory()->withPhone('01012345678')->suspended()->create();

    startPhoneSignIn()->assertCreated();
    verifyPhoneSignIn(signInCodeFromLog($this->logs))
        ->assertForbidden()
        ->assertJsonPath('code', 'account_suspended');

    expect(PersonalAccessToken::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(1);
});

it('counts wrong codes, and the sign-in ends when they are used up', function (): void {
    startPhoneSignIn();
    $code = signInCodeFromLog($this->logs);
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach ([4, 3, 2, 1, 0] as $left) {
        verifyPhoneSignIn($wrong)->assertUnprocessable()->assertJsonPath('code', 'verification_code_invalid');
    }

    verifyPhoneSignIn($code)->assertUnprocessable()->assertJsonPath('code', 'verification_code_expired');
    expect(User::query()->count())->toBe(0);
});

it('refuses a code typed for another number', function (): void {
    startPhoneSignIn('01012345678');

    verifyPhoneSignIn(signInCodeFromLog($this->logs), '01098765432')->assertUnprocessable()->assertJsonPath('code', 'verification_code_expired');
});

it('does not take the code of a number being confirmed by an account', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/api/v1/me/phone', ['phone' => '01012345678'])->assertCreated();
    $this->app['auth']->forgetGuards();

    verifyPhoneSignIn(signInCodeFromLog($this->logs))->assertUnprocessable()->assertJsonPath('code', 'verification_code_expired');
});

it('limits starts by number and by address, as confirming a number does', function (): void {
    foreach (range(1, 3) as $start) {
        startPhoneSignIn()->assertCreated();
    }

    startPhoneSignIn()->assertTooManyRequests()->assertJsonPath('code', 'too_many_attempts')->assertHeader('Retry-After');

    // Twenty an hour from one address, whatever the numbers.
    foreach (range(1, 17) as $index) {
        startPhoneSignIn('0101'.str_pad((string) $index, 7, '0', STR_PAD_LEFT))->assertCreated();
    }

    startPhoneSignIn('01155555555')->assertTooManyRequests();
});

it('refuses both routes while phone sign-in is off', function (): void {
    SignInSwitches::methods(['phone' => false]);

    startPhoneSignIn()->assertForbidden()->assertJsonPath('code', 'sign_in_method_disabled');
    verifyPhoneSignIn('123456')->assertForbidden()->assertJsonPath('code', 'sign_in_method_disabled');
});

it('refuses a number that is not an Egyptian mobile', function (): void {
    startPhoneSignIn('0482222222')->assertUnprocessable()->assertJsonPath('code', 'invalid_phone_number');
});

it('keeps the full number out of every log', function (): void {
    config(['logging.channels.single.path' => "{$this->logs}/laravel.log", 'logging.default' => 'single']);

    startPhoneSignIn();
    verifyPhoneSignIn(signInCodeFromLog($this->logs));

    $logged = implode("\n", array_map(file_get_contents(...), glob("{$this->logs}/*.log") ?: []));

    expect($logged)->not->toContain('1012345678')
        ->and(PhoneNumber::from('01012345678')->mask())->not->toContain('1012345678');
});
