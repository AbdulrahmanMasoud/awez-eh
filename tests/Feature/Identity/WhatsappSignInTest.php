<?php

declare(strict_types=1);

use App\Domains\Identity\Contracts\WhatsappClient;
use App\Domains\Identity\Enums\PhonePurpose;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Enums\WhatsappOutcome;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\WhatsappEvent;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\WhatsappWebhook;

beforeEach(function (): void {
    Date::setTestNow('2026-12-15 18:00:00');
    WhatsappWebhook::configure();

    $this->whatsapp = new WhatsappWebhook;
    $this->app->instance(WhatsappClient::class, $this->whatsapp);
});

/** A signed delivery from Meta's side, and the job it queues (sync in tests). */
function senderSays(string $sender, string $text): WhatsappEvent
{
    $messageId = 'wamid.'.Str::random(24);
    WhatsappWebhook::deliver(WhatsappWebhook::payload($sender, $text, $messageId))->assertOk();

    return WhatsappEvent::query()->where('message_id', $messageId)->sole();
}

function pollChallenge(string $id, string $device = 'Pixel 8'): TestResponse
{
    return test()->getJson("/api/v1/auth/phone/challenges/{$id}?device_name=".rawurlencode($device));
}

it('starts with a WhatsApp link and a challenge to poll', function (): void {
    $response = $this->postJson('/api/v1/auth/phone/start', ['phone' => '01012345678'])
        ->assertCreated()
        ->assertJsonPath('data.method', 'whatsapp')
        ->assertJsonPath('data.expires_at', '2026-12-15T18:10:00Z');

    $verification = PhoneVerification::query()->sole();
    $code = WhatsappWebhook::codeIn($response->json('data.link'));

    expect($response->json('data.challenge_id'))->toBe($verification->id)
        ->and($verification->purpose)->toBe(PhonePurpose::SignIn)
        ->and($verification->driver)->toBe(PhoneVerificationDriver::WhatsappInbound)
        ->and(rawurldecode((string) parse_url($response->json('data.link'), PHP_URL_QUERY)))->toBe("text=كود دخول عاوز إيه: {$code}");

    pollChallenge($verification->id)->assertStatus(202)->assertExactJson(['data' => ['status' => 'pending', 'expires_at' => '2026-12-15T18:10:00Z']]);
});

it('asks for the number: the code must come from it', function (): void {
    $this->postJson('/api/v1/auth/phone/start', [])->assertUnprocessable()->assertJsonValidationErrors('phone');
});

it('answers the token once the code arrives from that number, and only once', function (): void {
    $start = $this->postJson('/api/v1/auth/phone/start', ['phone' => '01012345678'])->assertCreated();
    $id = $start->json('data.challenge_id');

    $event = senderSays('201012345678', 'كود دخول عاوز إيه: '.WhatsappWebhook::codeIn($start->json('data.link')));

    $response = pollChallenge($id)->assertCreated();
    $user = User::query()->sole();

    expect($event->outcome)->toBe(WhatsappOutcome::Confirmed)
        ->and($response->json('data.token'))->toStartWith(PersonalAccessToken::query()->sole()->getKey().'|')
        ->and($user->phone?->e164())->toBe('+201012345678')
        ->and(PhoneVerification::query()->sole()->user_id)->toBe($user->id)
        ->and($this->whatsapp->sent)->toHaveCount(1);

    pollChallenge($id)->assertUnprocessable()->assertJsonPath('code', 'verification_code_expired');
    expect(PersonalAccessToken::query()->count())->toBe(1);
});

it('signs in the existing account of the sender, with 200', function (): void {
    $user = User::factory()->withPhone('01012345678')->create();
    $this->travel(1)->minutes();
    $start = $this->postJson('/api/v1/auth/phone/start', ['phone' => '01012345678']);

    senderSays('201012345678', WhatsappWebhook::codeIn($start->json('data.link')));

    pollChallenge($start->json('data.challenge_id'))->assertOk()->assertJsonPath('data.user.id', $user->id);
});

it('refuses a code sent from another number', function (): void {
    $start = $this->postJson('/api/v1/auth/phone/start', ['phone' => '01012345678']);

    $event = senderSays('201098765432', WhatsappWebhook::codeIn($start->json('data.link')));

    expect($event->outcome)->toBe(WhatsappOutcome::SenderMismatch)
        ->and(User::query()->count())->toBe(0);
    pollChallenge($start->json('data.challenge_id'))->assertStatus(202);
});

it('gives a suspended account nothing', function (): void {
    User::factory()->withPhone('01012345678')->suspended()->create();
    $start = $this->postJson('/api/v1/auth/phone/start', ['phone' => '01012345678']);

    $event = senderSays('201012345678', WhatsappWebhook::codeIn($start->json('data.link')));

    expect($event->outcome)->toBe(WhatsappOutcome::CodeUnknown);
    pollChallenge($start->json('data.challenge_id'))->assertStatus(202);
    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('expires with the challenge', function (): void {
    $start = $this->postJson('/api/v1/auth/phone/start', ['phone' => '01012345678']);
    $this->travel(11)->minutes();

    pollChallenge($start->json('data.challenge_id'))->assertUnprocessable()->assertJsonPath('code', 'verification_code_expired');
});

it('does not answer a confirmation an account started, nor an id that is none', function (): void {
    $other = PhoneVerification::factory()->create();

    pollChallenge($other->id)->assertNotFound();
    pollChallenge('not-an-id')->assertNotFound();
});

it('wants the device name', function (): void {
    $start = $this->postJson('/api/v1/auth/phone/start', ['phone' => '01012345678']);

    $this->getJson('/api/v1/auth/phone/challenges/'.$start->json('data.challenge_id'))->assertUnprocessable()->assertJsonValidationErrors('device_name');
});
