<?php

declare(strict_types=1);

use App\Domains\Identity\Actions\HandleWhatsappEvent;
use App\Domains\Identity\Actions\SweepWhatsappEvents;
use App\Domains\Identity\Contracts\WhatsappClient;
use App\Domains\Identity\Enums\WhatsappOutcome;
use App\Domains\Identity\Jobs\ProcessWhatsappEvent;
use App\Domains\Identity\Jobs\SweepWhatsapp;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\WhatsappEvent;
use App\Support\PhoneNumber;
use Database\Factories\PhoneVerificationFactory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\WhatsappWebhook;

beforeEach(function (): void {
    Date::setTestNow('2026-12-14 18:00:00');
    WhatsappWebhook::configure();

    $this->whatsapp = new WhatsappWebhook;
    $this->app->instance(WhatsappClient::class, $this->whatsapp);

    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

/** Starts a confirmation through the API and answers its code. */
function startOnWhatsapp(?string $phone = null): string
{
    return WhatsappWebhook::codeIn(test()->postJson('/api/v1/me/phone', array_filter(['phone' => $phone]))->assertCreated()->json('data.link'));
}

/** A message arrives and its job runs, as the webhook and the queue do it. */
function whatsappSays(string $sender, string $text): WhatsappEvent
{
    $messageId = 'wamid.'.Str::random(24);
    WhatsappWebhook::deliver(WhatsappWebhook::payload($sender, $text, $messageId))->assertOk();

    return WhatsappEvent::query()->where('message_id', $messageId)->sole();
}

it('confirms the number the code came from, and says so in the chat', function (): void {
    $code = startOnWhatsapp();
    $this->getJson('/api/v1/me')->assertJsonPath('data.needs_phone', true);

    $this->travel(2)->minutes();
    $event = whatsappSays('201012345678', "كود تأكيد عاوز إيه: {$code}");

    $user = $this->user->refresh();
    $verification = PhoneVerification::query()->sole();

    expect($event->outcome)->toBe(WhatsappOutcome::Confirmed)
        ->and($event->processed_at?->toIso8601ZuluString())->toBe('2026-12-14T18:02:00Z')
        ->and($event->replied_at)->not->toBeNull()
        ->and($user->phone?->e164())->toBe('+201012345678')
        ->and($user->phone_verified_at?->toIso8601ZuluString())->toBe('2026-12-14T18:02:00Z')
        // The confirmation learned its number from the sender.
        ->and($verification->phone?->e164())->toBe('+201012345678')
        ->and($verification->confirmed_at)->not->toBeNull()
        ->and($this->whatsapp->sent)->toBe([['to' => '+201012345678', 'body' => 'تم تأكيد رقمك ✅ ارجع لتطبيق «عاوز إيه».']]);

    $this->getJson('/api/v1/me')->assertJsonPath('data.needs_phone', false);
});

it('reads a code typed in Arabic-Indic digits and answers in the account\'s language', function (): void {
    $this->user->forceFill(['locale' => 'en'])->save();
    $code = startOnWhatsapp();

    $event = whatsappSays('201112345678', strtr($code, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']));

    expect($event->outcome)->toBe(WhatsappOutcome::Confirmed)
        ->and($this->whatsapp->sent[0]['body'])->toBe('Your number is confirmed ✅ Go back to the Awez Eh app.');
});

it('confirms once however often the job runs, and replies once', function (): void {
    $code = startOnWhatsapp();
    $event = whatsappSays('201012345678', $code);

    $confirmedAt = $this->user->refresh()->phone_verified_at;
    $this->travel(5)->minutes();

    foreach (range(1, 3) as $again) {
        ProcessWhatsappEvent::dispatchSync($event->id);
    }

    expect($this->whatsapp->sent)->toHaveCount(1)
        ->and($this->user->refresh()->phone_verified_at?->equalTo($confirmedAt))->toBeTrue()
        ->and($event->refresh()->processed_at?->toIso8601ZuluString())->toBe('2026-12-14T18:00:00Z');
});

it('does nothing more when Meta delivers the same message again', function (): void {
    $code = startOnWhatsapp();
    $body = WhatsappWebhook::payload('201012345678', $code, 'wamid.REPLAYED');

    WhatsappWebhook::deliver($body)->assertOk();
    WhatsappWebhook::deliver($body)->assertOk();

    expect(WhatsappEvent::query()->count())->toBe(1)
        ->and($this->whatsapp->sent)->toHaveCount(1);
});

it('gives the reply back for the next try when WhatsApp cannot be reached, without confirming twice', function (): void {
    $code = startOnWhatsapp();
    $event = WhatsappEvent::factory()->saying($code, '201012345678')->create();
    $this->whatsapp->failures = 1;

    expect(fn () => resolve(HandleWhatsappEvent::class)->handle($event->id))->toThrow(RuntimeException::class);

    // The number is confirmed already; only the reply is owed.
    expect($this->user->refresh()->phone?->e164())->toBe('+201012345678')
        ->and($event->refresh()->outcome)->toBe(WhatsappOutcome::Confirmed)
        ->and($event->replied_at)->toBeNull()
        ->and($this->whatsapp->sent)->toBe([]);

    expect(resolve(HandleWhatsappEvent::class)->handle($event->id))->toBe(WhatsappOutcome::Confirmed)
        ->and($event->refresh()->replied_at)->not->toBeNull()
        ->and($this->whatsapp->sent)->toHaveCount(1);
});

it('accepts the code only from the number the app asked for', function (): void {
    $code = startOnWhatsapp('01012345678');

    $other = whatsappSays('201112345678', $code);

    expect($other->outcome)->toBe(WhatsappOutcome::SenderMismatch)
        ->and($this->user->refresh()->phone)->toBeNull()
        ->and(PhoneVerification::query()->sole()->attempts)->toBe(1)
        ->and($this->whatsapp->sent[0])->toBe(['to' => '+201112345678', 'body' => 'الكود ده مطلوب لرقم تاني. ابعته من الرقم اللي كتبته في التطبيق، أو ابدأ التأكيد من جديد.']);

    expect(whatsappSays('201012345678', $code)->outcome)->toBe(WhatsappOutcome::Confirmed)
        ->and($this->user->refresh()->phone?->e164())->toBe('+201012345678');
});

it('answers a code that matches nothing: wrong, expired, used, of another driver, out of attempts', function (Closure $arrange): void {
    $code = $arrange($this);

    $event = whatsappSays('201012345678', $code);

    expect($event->outcome)->toBe(WhatsappOutcome::CodeUnknown)
        ->and($this->user->refresh()->phone)->toBeNull()
        ->and($this->whatsapp->sent)->toBe([['to' => '+201012345678', 'body' => 'الكود ده مش صحيح أو انتهت صلاحيته. اطلب كود جديد من التطبيق وابعته تاني.']]);
})->with([
    'a wrong code' => [fn (): string => startOnWhatsapp() === '000000' ? '111111' : '000000'],
    'an expired code' => [function ($test): string {
        $code = startOnWhatsapp();
        $test->travel(10)->minutes();

        return $code;
    }],
    'a code replaced by a newer start' => [function (): string {
        $old = startOnWhatsapp();
        startOnWhatsapp();

        return $old;
    }],
    'the code of a log confirmation' => [function ($test): string {
        PhoneVerification::factory()->for($test->user)->create();

        return PhoneVerificationFactory::CODE;
    }],
    'a confirmation out of attempts' => [function (): string {
        $code = startOnWhatsapp('01112345678');
        PhoneVerification::query()->update(['attempts' => 5]);

        return $code;
    }],
    'the account was suspended meanwhile' => [function ($test): string {
        $code = startOnWhatsapp();
        $test->user->forceFill(['status' => 'suspended', 'suspended_at' => Date::now()])->save();

        return $code;
    }],
]);

it('never confirms a number another account holds', function (): void {
    $holder = User::factory()->withPhone('01012345678')->create();
    $code = startOnWhatsapp();

    $event = whatsappSays('201012345678', $code);

    expect($event->outcome)->toBe(WhatsappOutcome::PhoneTaken)
        ->and($this->user->refresh()->phone)->toBeNull()
        ->and($holder->refresh()->phone?->e164())->toBe('+201012345678')
        ->and(PhoneVerification::query()->sole()->confirmed_at)->toBeNull()
        // In the language of the account that holds the number: the chat is theirs.
        ->and($this->whatsapp->sent[0]['body'])->toBe('الرقم ده مؤكَّد على حساب تاني في «عاوز إيه».');
});

it('confirms for the account that started, never for another one waiting', function (): void {
    $mine = startOnWhatsapp();
    $other = User::factory()->create();
    Sanctum::actingAs($other);
    $theirs = startOnWhatsapp();

    whatsappSays('201012345678', $theirs);

    expect($other->refresh()->phone?->e164())->toBe('+201012345678')
        ->and($this->user->refresh()->phone)->toBeNull()
        ->and($mine)->not->toBe($theirs);
});

it('lets an account change to a new number the same way', function (): void {
    $this->user->forceFill(['phone' => PhoneNumber::from('01012345678'), 'phone_verified_at' => Date::now()])->save();
    $code = startOnWhatsapp();

    expect(whatsappSays('201512345678', $code)->outcome)->toBe(WhatsappOutcome::Confirmed)
        ->and($this->user->refresh()->phone?->e164())->toBe('+201512345678');
});

it('stops matching a number that sent five wrong codes in an hour, even the right one', function (): void {
    $code = startOnWhatsapp();
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $guess) {
        expect(whatsappSays('201012345678', $wrong)->outcome)->toBe(WhatsappOutcome::CodeUnknown);
    }

    expect(whatsappSays('201012345678', $code)->outcome)->toBe(WhatsappOutcome::TooManyAttempts)
        ->and($this->user->refresh()->phone)->toBeNull()
        ->and(end($this->whatsapp->sent)['body'])->toBe('محاولات كتير. استنى ساعة وبعدين اطلب كود جديد من التطبيق.')
        // Another number is not held back by it.
        ->and(whatsappSays('201112345678', $wrong)->outcome)->toBe(WhatsappOutcome::CodeUnknown);

    // The warning comes once, not with every further guess.
    $sent = count($this->whatsapp->sent);
    expect(whatsappSays('201012345678', $wrong)->outcome)->toBe(WhatsappOutcome::TooManyAttempts)
        ->and($this->whatsapp->sent)->toHaveCount($sent);

    $this->travel(61)->minutes();
    $fresh = startOnWhatsapp();

    expect(whatsappSays('201012345678', $fresh)->outcome)->toBe(WhatsappOutcome::Confirmed);
});

it('answers any other message once a day per number, pointing to the app', function (): void {
    $first = whatsappSays('201012345678', 'السلام عليكم، عندكم شقق؟');
    $second = whatsappSays('201012345678', 'ألو؟');
    $picture = WhatsappEvent::factory()->create(['sender' => '201012345678', 'payload' => ['from' => '201012345678', 'id' => 'wamid.PIC', 'type' => 'image']]);
    resolve(HandleWhatsappEvent::class)->handle($picture->id);
    $another = whatsappSays('201112345678', 'مرحبا');

    expect([$first->outcome, $second->outcome, $picture->refresh()->outcome, $another->outcome])->each->toBe(WhatsappOutcome::Other)
        ->and($first->replied_at)->not->toBeNull()
        ->and($second->replied_at)->toBeNull()
        ->and($picture->replied_at)->toBeNull()
        ->and(array_column($this->whatsapp->sent, 'to'))->toBe(['+201012345678', '+201112345678'])
        ->and($this->whatsapp->sent[0]['body'])->toBe('أهلًا بيك في «عاوز إيه» 👋 الرقم ده لتأكيد أرقام الموبايل بس. كل اللي محتاجه هتلاقيه في التطبيق.');

    $this->travel(24)->hours();
    $this->travel(1)->minutes();

    expect(whatsappSays('201012345678', 'صباح الخير')->replied_at)->not->toBeNull()
        ->and($this->whatsapp->sent)->toHaveCount(3);
});

it('still answers a code after an automatic reply the same day', function (): void {
    whatsappSays('201012345678', 'ألو');
    $code = startOnWhatsapp();

    whatsappSays('201012345678', $code);

    expect(array_column($this->whatsapp->sent, 'body'))->toHaveCount(2)
        ->and($this->whatsapp->sent[1]['body'])->toBe('تم تأكيد رقمك ✅ ارجع لتطبيق «عاوز إيه».');
});

it('confirms only Egyptian mobiles and never answers another country\'s number', function (): void {
    $code = startOnWhatsapp();

    $event = whatsappSays('966512345678', $code);

    expect($event->outcome)->toBe(WhatsappOutcome::UnsupportedNumber)
        ->and($event->replied_at)->toBeNull()
        ->and($this->user->refresh()->phone)->toBeNull()
        ->and($this->whatsapp->sent)->toBe([]);
});

it('does not answer a message older than WhatsApp\'s free day', function (): void {
    $code = startOnWhatsapp();
    $event = WhatsappEvent::factory()->saying($code, '201012345678')->create(['received_at' => Date::now()->subHours(24)]);

    resolve(HandleWhatsappEvent::class)->handle($event->id);

    expect($event->refresh()->outcome)->toBe(WhatsappOutcome::Confirmed)
        ->and($event->replied_at)->toBeNull()
        ->and($this->whatsapp->sent)->toBe([]);
});

it('ignores an event that is gone', function (): void {
    expect(resolve(HandleWhatsappEvent::class)->handle((string) Str::uuid7()))->toBeNull()
        ->and($this->whatsapp->sent)->toBe([]);
});

it('queues again what nobody read and deletes what is older than 30 days', function (): void {
    Queue::fake();
    $stuck = WhatsappEvent::factory()->create(['received_at' => Date::now()->subMinutes(5)]);
    $fresh = WhatsappEvent::factory()->create(['received_at' => Date::now()->subMinutes(4)]);
    $read = WhatsappEvent::factory()->processed(WhatsappOutcome::Other)->create(['received_at' => Date::now()->subDays(30)]);
    $old = WhatsappEvent::factory()->processed(WhatsappOutcome::Confirmed)->create(['received_at' => Date::now()->subDays(30)->subSecond()]);

    expect(resolve(SweepWhatsappEvents::class)->handle())->toBe(['queued' => 1, 'deleted' => 1])
        ->and(WhatsappEvent::query()->pluck('id')->sort()->values()->all())->toBe(collect([$stuck->id, $fresh->id, $read->id])->sort()->values()->all())
        ->and(WhatsappEvent::query()->whereKey($old->id)->exists())->toBeFalse();
    Queue::assertPushed(ProcessWhatsappEvent::class, fn (ProcessWhatsappEvent $job): bool => $job->eventId === $stuck->id);
    Queue::assertPushed(ProcessWhatsappEvent::class, 1);
});

it('runs the sweep every ten minutes', function (): void {
    $event = collect(resolve(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->description, SweepWhatsapp::class));

    expect($event?->expression)->toBe('*/10 * * * *');
});

it('sends a reply through the Cloud API as one text message', function (): void {
    config([
        'awez.whatsapp.client' => 'cloud',
        'awez.whatsapp.phone_number_id' => '106540352242922',
        'awez.whatsapp.access_token' => 'token-of-the-tests',
        'awez.whatsapp.graph_url' => 'https://graph.facebook.com/v23.0/',
    ]);
    $this->app->forgetInstance(WhatsappClient::class);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT']]])]);
    $code = startOnWhatsapp();

    whatsappSays('201012345678', $code);

    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => $request->url() === 'https://graph.facebook.com/v23.0/106540352242922/messages'
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer token-of-the-tests')
        && $request->data() === [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => '201012345678',
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => 'تم تأكيد رقمك ✅ ارجع لتطبيق «عاوز إيه».'],
        ]);
});

it('treats a refusal or a dead line of the Cloud API as a reply still owed', function (Closure $fake): void {
    config(['awez.whatsapp.client' => 'cloud', 'awez.whatsapp.phone_number_id' => '1', 'awez.whatsapp.access_token' => 'token-of-the-tests']);
    $this->app->forgetInstance(WhatsappClient::class);
    $fake();
    $code = startOnWhatsapp();
    $event = WhatsappEvent::factory()->saying($code, '201012345678')->create();

    expect(fn () => resolve(HandleWhatsappEvent::class)->handle($event->id))->toThrow(RuntimeException::class)
        ->and($event->refresh()->replied_at)->toBeNull()
        ->and($event->outcome)->toBe(WhatsappOutcome::Confirmed);
})->with([
    'a 401' => [fn (): Closure => fn () => Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token']], 401)])],
    'a 500' => [fn (): Closure => fn () => Http::fake(['graph.facebook.com/*' => Http::response('', 500)])],
    'no connection' => [fn (): Closure => fn () => Http::fake(['graph.facebook.com/*' => Http::failedConnection()])],
]);

it('refuses the Cloud client without its id and token', function (): void {
    config(['awez.whatsapp.client' => 'cloud', 'awez.whatsapp.phone_number_id' => null]);
    $this->app->forgetInstance(WhatsappClient::class);

    expect(fn () => resolve(WhatsappClient::class))->toThrow(LogicException::class, 'AWEZ_WHATSAPP_PHONE_NUMBER_ID is missing');
});

it('writes replies to its own log with the number masked, and nothing a resident wrote anywhere', function (): void {
    $logs = storage_path('framework/testing/logs-'.Str::random(8));
    File::ensureDirectoryExists($logs);
    config([
        'logging.channels.whatsapp.path' => "{$logs}/whatsapp.log",
        'logging.channels.single.path' => "{$logs}/laravel.log",
        'logging.channels.json.path' => "{$logs}/laravel.json",
        'logging.channels.stack.channels' => ['single', 'json'],
        'logging.default' => 'stack',
    ]);
    $this->app->forgetInstance(WhatsappClient::class);
    $code = startOnWhatsapp();

    whatsappSays('201012345678', "كود تأكيد عاوز إيه: {$code}");
    whatsappSays('201112345678', 'رسالة خاصة جدا');

    $written = collect(File::files($logs))->map(fn ($file): string => $file->getContents())->implode("\n");
    File::deleteDirectory($logs);

    expect($written)->toContain('WhatsApp reply to 010*****678: تم تأكيد رقمك')
        ->not->toContain('1012345678')
        ->not->toContain('1112345678')
        ->not->toContain($code)
        ->not->toContain('رسالة خاصة جدا');
});
