<?php

declare(strict_types=1);

use App\Domains\Identity\Contracts\PhoneVerifier;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\PhoneCodeHasher;
use App\Exceptions\InvalidPhoneNumber;
use App\Providers\IdentityServiceProvider;
use Illuminate\Support\Facades\Date;
use Laravel\Sanctum\Sanctum;
use Tests\Support\WhatsappWebhook;

beforeEach(function (): void {
    Date::setTestNow('2026-12-14 18:00:00');
    WhatsappWebhook::configure();

    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

it('starts with no number: a link to our WhatsApp with a ready message and a one-time code', function (): void {
    $response = $this->postJson('/api/v1/me/phone')
        ->assertCreated()
        ->assertJsonPath('data.method', 'whatsapp')
        ->assertJsonPath('data.expires_at', '2026-12-14T18:10:00Z')
        ->assertJsonMissingPath('data.length');

    $link = $response->json('data.link');
    $code = WhatsappWebhook::codeIn($link);
    $verification = PhoneVerification::query()->sole();

    expect($link)->toStartWith('https://wa.me/201000000000?text=')
        ->and(rawurldecode((string) parse_url($link, PHP_URL_QUERY)))->toBe("text=كود تأكيد عاوز إيه: {$code}")
        ->and($code)->toMatch('/\A\d{6}\z/')
        ->and($verification->user_id)->toBe($this->user->id)
        ->and($verification->phone)->toBeNull()
        ->and($verification->driver)->toBe(PhoneVerificationDriver::WhatsappInbound)
        // Only the HMAC of the code is kept (invariant 8).
        ->and($verification->code_hash)->toBe(resolve(PhoneCodeHasher::class)->hash($code))
        ->and($verification->getRawOriginal('code_hash'))->not->toContain($code)
        // Nothing is confirmed by starting.
        ->and($this->user->refresh()->phone)->toBeNull();
});

it('writes the ready message in the account\'s language', function (): void {
    $this->user->forceFill(['locale' => 'en'])->save();

    $link = $this->postJson('/api/v1/me/phone')->assertCreated()->json('data.link');

    expect(rawurldecode((string) parse_url($link, PHP_URL_QUERY)))->toStartWith('text=Awez Eh confirmation code: ');
});

it('keeps the number when the app gives one', function (): void {
    $this->postJson('/api/v1/me/phone', ['phone' => '010 1234 5678'])->assertCreated()->assertJsonPath('data.method', 'whatsapp');

    expect(PhoneVerification::query()->sole()->phone?->e164())->toBe('+201012345678');
});

it('refuses a number that is not an Egyptian mobile, and one another account confirmed', function (): void {
    User::factory()->withPhone('01012345678')->create();

    $this->postJson('/api/v1/me/phone', ['phone' => '12345'])->assertUnprocessable()->assertJsonPath('code', 'invalid_phone_number');
    $this->postJson('/api/v1/me/phone', ['phone' => '01012345678'])->assertConflict()->assertJsonPath('code', 'phone_taken');

    expect(PhoneVerification::query()->count())->toBe(0);
});

it('replaces an open confirmation and never gives two open ones the same code', function (): void {
    $first = WhatsappWebhook::codeIn($this->postJson('/api/v1/me/phone')->assertCreated()->json('data.link'));
    $second = WhatsappWebhook::codeIn($this->postJson('/api/v1/me/phone')->assertCreated()->json('data.link'));

    expect(PhoneVerification::query()->open()->count())->toBe(1)
        ->and(PhoneVerification::query()->count())->toBe(2);

    // With one-digit codes, ten accounts hold every code there is: each gets its own.
    config(['awez.phone_verification.code_length' => 1]);
    $codes = collect(range(1, 10))->map(function (): string {
        $link = resolve(PhoneVerifier::class)->start(User::factory()->create(), null, '10.0.0.1')->link;
        parse_str((string) parse_url((string) $link, PHP_URL_QUERY), $query);

        return substr((string) $query['text'], -1);
    });

    expect($codes->unique()->count())->toBe(10)
        ->and([$first, $second])->each->toMatch('/\A\d{6}\z/');
});

it('counts the limits of the account and the address when there is no number', function (): void {
    foreach (range(1, 5) as $start) {
        $this->postJson('/api/v1/me/phone')->assertCreated();
    }

    $this->postJson('/api/v1/me/phone')->assertTooManyRequests()->assertJsonPath('code', 'too_many_attempts')->assertHeader('Retry-After');
});

it('never confirms a WhatsApp confirmation by typing its code back', function (): void {
    $code = WhatsappWebhook::codeIn($this->postJson('/api/v1/me/phone', ['phone' => '01012345678'])->assertCreated()->json('data.link'));

    // The app holds the code, so it proves nothing about who owns the number.
    $this->postJson('/api/v1/me/phone/confirm', ['code' => $code])->assertUnprocessable()->assertJsonPath('code', 'verification_code_expired');

    expect($this->user->refresh()->phone)->toBeNull()
        ->and(PhoneVerification::query()->sole()->confirmed_at)->toBeNull();
});

it('still needs a number with the log driver', function (): void {
    config(['awez.phone_verification.driver' => 'log']);

    $this->postJson('/api/v1/me/phone')->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors('phone');

    expect(fn () => resolve(PhoneVerifier::class)->start($this->user, null, '10.0.0.1'))->toThrow(InvalidPhoneNumber::class);
});

it('refuses to run on WhatsApp half set up', function (string $missing, string $name): void {
    config(["awez.whatsapp.{$missing}" => null]);

    expect(fn () => new IdentityServiceProvider(app())->requireWhatsappSettings())
        ->toThrow(LogicException::class, "WhatsApp is not set up: {$name} is missing.");
})->with([
    ['number', 'AWEZ_WHATSAPP_NUMBER'],
    ['app_secret', 'AWEZ_WHATSAPP_APP_SECRET'],
    ['verify_token', 'AWEZ_WHATSAPP_VERIFY_TOKEN'],
]);

it('asks for no WhatsApp setting while another driver confirms numbers', function (): void {
    config(['awez.phone_verification.driver' => 'log', 'awez.whatsapp.number' => null, 'awez.whatsapp.app_secret' => null]);

    new IdentityServiceProvider(app())->requireWhatsappSettings();

    expect(config('awez.whatsapp.number'))->toBeNull();
});
