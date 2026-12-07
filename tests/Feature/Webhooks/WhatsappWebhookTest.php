<?php

declare(strict_types=1);

use App\Domains\Identity\Jobs\ProcessWhatsappEvent;
use App\Domains\Identity\Models\WhatsappEvent;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\WhatsappWebhook;

beforeEach(function (): void {
    Date::setTestNow('2026-12-14 18:00:00');
    WhatsappWebhook::configure();
    Queue::fake();
});

it('answers Meta\'s challenge when it brings our verify token', function (): void {
    $this->get(WhatsappWebhook::PATH.'?hub.mode=subscribe&hub.verify_token='.WhatsappWebhook::VERIFY_TOKEN.'&hub.challenge=1158201444')
        ->assertOk()
        ->assertContent('1158201444')
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
});

it('refuses the challenge with another token, another mode or no token configured', function (string $query, ?string $configured): void {
    config(['awez.whatsapp.verify_token' => $configured]);

    $this->get(WhatsappWebhook::PATH.'?'.$query)->assertForbidden();
})->with([
    'a wrong token' => ['hub.mode=subscribe&hub.verify_token=guess&hub.challenge=1', WhatsappWebhook::VERIFY_TOKEN],
    'no token' => ['hub.mode=subscribe&hub.challenge=1', WhatsappWebhook::VERIFY_TOKEN],
    'another mode' => ['hub.mode=unsubscribe&hub.verify_token='.WhatsappWebhook::VERIFY_TOKEN.'&hub.challenge=1', WhatsappWebhook::VERIFY_TOKEN],
    'nothing configured, an empty token sent' => ['hub.mode=subscribe&hub.verify_token=&hub.challenge=1', null],
    'an empty token configured' => ['hub.mode=subscribe&hub.verify_token=&hub.challenge=1', ''],
]);

it('stores a signed message once, queues its job and answers 200 with nothing', function (): void {
    $body = WhatsappWebhook::payload('201012345678', 'كود تأكيد عاوز إيه: 482913', 'wamid.FIRST');

    WhatsappWebhook::deliver($body)->assertOk()->assertContent('');

    $event = WhatsappEvent::query()->sole();

    expect($event->message_id)->toBe('wamid.FIRST')
        ->and($event->sender)->toBe('201012345678')
        ->and($event->text())->toBe('كود تأكيد عاوز إيه: 482913')
        ->and($event->payload['type'])->toBe('text')
        ->and($event->received_at->toIso8601ZuluString())->toBe('2026-12-14T18:00:00Z')
        // Read by the job, not by the request.
        ->and($event->processed_at)->toBeNull()
        ->and($event->outcome)->toBeNull();

    Queue::assertPushed(ProcessWhatsappEvent::class, fn (ProcessWhatsappEvent $job): bool => $job->eventId === $event->id);
    Queue::assertPushed(ProcessWhatsappEvent::class, 1);
    // Nothing leaves the request: Http::preventStrayRequests() would have thrown.
    Http::assertNothingSent();
});

it('does nothing with a message it has seen before', function (): void {
    $body = WhatsappWebhook::payload('201012345678', '482913', 'wamid.SAME');

    WhatsappWebhook::deliver($body)->assertOk();
    WhatsappWebhook::deliver($body)->assertOk();
    WhatsappWebhook::deliver(WhatsappWebhook::payload('201012345678', 'something else', 'wamid.SAME'))->assertOk();

    expect(WhatsappEvent::query()->count())->toBe(1)
        ->and(WhatsappEvent::query()->sole()->text())->toBe('482913');
    Queue::assertPushed(ProcessWhatsappEvent::class, 1);
});

it('refuses a delivery it cannot prove is Meta\'s, and stores nothing', function (?string $signature, ?string $secret): void {
    config(['awez.whatsapp.app_secret' => $secret]);
    $body = WhatsappWebhook::payload('201012345678', '482913');

    test()->call('POST', WhatsappWebhook::PATH, server: array_filter([
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $signature === 'valid' ? WhatsappWebhook::signature($body) : $signature,
    ]), content: $body)->assertForbidden();

    expect(WhatsappEvent::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'no signature' => [null, WhatsappWebhook::APP_SECRET],
    'signed with another secret' => [WhatsappWebhook::signature('{}', 'another-secret'), WhatsappWebhook::APP_SECRET],
    'the hash without its prefix' => [hash_hmac('sha256', 'x', WhatsappWebhook::APP_SECRET), WhatsappWebhook::APP_SECRET],
    'sha1, the old header\'s way' => ['sha1='.hash_hmac('sha1', 'x', WhatsappWebhook::APP_SECRET), WhatsappWebhook::APP_SECRET],
    'no secret configured' => ['valid', null],
    'an empty secret configured' => ['sha256='.hash_hmac('sha256', 'x', ''), ''],
]);

it('refuses a body changed after it was signed', function (): void {
    $body = WhatsappWebhook::payload('201012345678', '482913');

    WhatsappWebhook::deliver(str_replace('201012345678', '201112345678', $body), WhatsappWebhook::signature($body))->assertForbidden();

    expect(WhatsappEvent::query()->count())->toBe(0);
});

it('accepts a signed delivery with no message in it and stores nothing', function (string $body): void {
    WhatsappWebhook::deliver($body)->assertOk();

    expect(WhatsappEvent::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'the status of a message of ours' => [fn (): string => (string) file_get_contents(base_path('tests/Fixtures/whatsapp/status.json'))],
    'an empty object' => ['{}'],
    'a message with no id' => ['{"entry":[{"changes":[{"value":{"messages":[{"from":"201012345678","type":"text"}]}}]}]}'],
    'a sender that is not digits' => ['{"entry":[{"changes":[{"value":{"messages":[{"from":"abc","id":"wamid.X","type":"text"}]}}]}]}'],
    'not JSON' => ['hello'],
]);

it('stores every message of a delivery that carries several', function (): void {
    $one = json_decode(WhatsappWebhook::payload('201012345678', 'first', 'wamid.ONE'), true);
    $two = json_decode(WhatsappWebhook::payload('201112345678', 'second', 'wamid.TWO', 'image-message'), true);
    $one['entry'][] = $two['entry'][0];

    WhatsappWebhook::deliver((string) json_encode($one))->assertOk();

    expect(WhatsappEvent::query()->orderBy('message_id')->pluck('sender', 'message_id')->all())->toBe(['wamid.ONE' => '201012345678', 'wamid.TWO' => '201112345678'])
        // A picture is stored like any message; it has no text.
        ->and(WhatsappEvent::query()->where('message_id', 'wamid.TWO')->sole()->text())->toBeNull();
    Queue::assertPushed(ProcessWhatsappEvent::class, 2);
});

it('needs no session, no CSRF token and no account', function (): void {
    $route = app('router')->getRoutes()->getByName('webhooks.whatsapp.receive');

    expect($route?->gatherMiddleware())->toBe([]);
});
