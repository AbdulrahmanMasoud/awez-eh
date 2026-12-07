<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Requests\Actions\ReplyToRequest;
use App\Domains\Requests\Data\ReplyDraft;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Exceptions\RequestNotOpen;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Notifications\NewReplyToRequest;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Brick\Money\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->owner = User::factory()->withPhone()->create();
    $this->trade = Trade::factory()->create();
    $this->request = ServiceRequest::factory()->for($this->owner)->create([
        'area' => RequestArea::Services, 'trade_id' => $this->trade->id, 'expires_at' => now()->addDays(7),
    ]);
    $this->craftsman = Provider::factory()->published()->verified()->withTrade($this->trade)->create(['display_name' => 'الأسطى محمود للسباكة']);
    RequestMatch::factory()->for($this->request, 'request')->for($this->craftsman->user)->create();
    $this->actingAs($this->craftsman->user, 'sanctum');
});

it('stores a reply with its price as Money, counts it, and tells the owner once', function (): void {
    $response = $this->postJson("/api/v1/requests/{$this->request->id}/replies", ['body' => '  أقدر أجيلك خلال ساعة، والمعاينة مجانًا.  ', 'offered_price' => '350.75'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'أقدر أجيلك خلال ساعة، والمعاينة مجانًا.')
        ->assertJsonPath('data.offered_price', ['amount' => '350.75', 'currency' => 'EGP'])
        ->assertJsonPath('data.mine', true)
        ->assertJsonPath('data.request_id', $this->request->id)
        // The resident opens the craftsman's profile from the reply.
        ->assertJsonPath('data.replier.provider', ['id' => $this->craftsman->id, 'display_name' => 'الأسطى محمود للسباكة', 'verified' => true])
        ->assertJsonPath('data.replier.place', null)
        ->assertJsonPath('data.replier.name', $this->craftsman->user->name);

    $reply = RequestReply::query()->sole();

    expect($reply->id)->toBe($response->json('data.id'))
        ->and($reply->user_id)->toBe($this->craftsman->user_id)
        // Invariant 3: piasters in a bigint, never a float.
        ->and($reply->offered_price?->isEqualTo(Money::of('350.75', 'EGP')))->toBeTrue()
        ->and($reply->getRawOriginal('offered_price'))->toBe(35075)
        ->and($this->request->refresh()->replies_count)->toBe(1);

    $notification = $this->owner->notifications()->sole();

    expect($notification->type)->toBe(NewReplyToRequest::class)
        ->and($notification->data)->toMatchArray([
            'type' => 'request_replied',
            'request_id' => $this->request->id,
            'reply_id' => $reply->id,
            'title' => 'حد رد على طلبك',
            'body' => 'أقدر أجيلك خلال ساعة، والمعاينة مجانًا.',
        ])
        ->and($this->craftsman->user->notifications()->count())->toBe(0);
});

it('takes one reply per account per request: a second is refused, an edit is not counted or announced again', function (): void {
    $id = $this->postJson("/api/v1/requests/{$this->request->id}/replies", ['body' => 'أقدر أجيلك خلال ساعة.', 'offered_price' => '350'])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/requests/{$this->request->id}/replies", ['body' => 'رد تاني'])
        ->assertConflict()
        ->assertJsonPath('code', 'already_replied')
        ->assertJsonPath('message', 'رديت على الطلب ده قبل كده. عدّل ردك.');

    $this->patchJson("/api/v1/requests/{$this->request->id}/replies/{$id}", ['body' => 'أقدر أجيلك بكرة الصبح.'])
        ->assertOk()
        ->assertJsonPath('data.body', 'أقدر أجيلك بكرة الصبح.')
        // The whole reply is rewritten: no price sent, no price kept.
        ->assertJsonPath('data.offered_price', null);

    expect(RequestReply::query()->count())->toBe(1)
        ->and($this->request->refresh()->replies_count)->toBe(1)
        ->and(DatabaseNotification::query()->count())->toBe(1);
});

it('refuses a second reply of one account in the database too', function (): void {
    $reply = RequestReply::factory()->for($this->request, 'request')->for($this->craftsman->user)->create();

    expect(fn () => DB::transaction(fn () => RequestReply::factory()->create(['request_id' => $reply->request_id, 'user_id' => $reply->user_id])))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('refuses a phone number or a link in a reply, when written and when edited', function (string $body, string $message): void {
    $this->postJson("/api/v1/requests/{$this->request->id}/replies", ['body' => $body])
        ->assertUnprocessable()
        ->assertJsonPath('errors.body.0', $message);

    $reply = RequestReply::factory()->for($this->request, 'request')->for($this->craftsman->user)->create(['body' => 'أقدر أجيلك خلال ساعة.']);

    $this->patchJson("/api/v1/requests/{$this->request->id}/replies/{$reply->id}", ['body' => $body])
        ->assertUnprocessable()
        ->assertJsonPath('errors.body.0', $message);

    expect($reply->refresh()->body)->toBe('أقدر أجيلك خلال ساعة.')
        ->and(RequestReply::query()->count())->toBe(1);
})->with([
    'ASCII digits' => ['كلمني 01012345678', 'متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات.'],
    'Eastern Arabic digits, spaced' => ['كلمني ٠١٠ ١٢٣٤ ٥٦٧٨', 'متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات.'],
    'a link' => ['شوف شغلي على facebook.com/sabak', 'متكتبش لينك أو إيميل هنا. التواصل بيكون من الملف أو من الشات.'],
]);

it('refuses a reply that is not well formed', function (array $body, string $field): void {
    $this->postJson("/api/v1/requests/{$this->request->id}/replies", $body)->assertUnprocessable()->assertJsonValidationErrors($field, 'errors');
})->with([
    'no body' => [[], 'body'],
    'a body of 1001 characters' => [['body' => str_repeat('س', 1001)], 'body'],
    'a price of zero' => [['body' => 'أقدر أجيلك خلال ساعة.', 'offered_price' => '0'], 'offered_price'],
    'a price with three decimals' => [['body' => 'أقدر أجيلك خلال ساعة.', 'offered_price' => '1.555'], 'offered_price'],
]);

it('takes no reply and no edit once the request is closed or past its expiry', function (): void {
    $reply = RequestReply::factory()->for($this->request, 'request')->for($this->craftsman->user)->create(['body' => 'أقدر أجيلك خلال ساعة.']);
    $this->request->forceFill(['status' => 'closed'])->save();

    $this->patchJson("/api/v1/requests/{$this->request->id}/replies/{$reply->id}", ['body' => 'أقدر أجيلك بكرة الصبح.'])
        ->assertConflict()
        ->assertJsonPath('code', 'request_not_open');

    $this->postJson("/api/v1/requests/{$this->request->id}/replies", ['body' => 'رد بعد القفل'])->assertNotFound();

    expect($reply->refresh()->body)->toBe('أقدر أجيلك خلال ساعة.')
        ->and($this->request->replies()->count())->toBe(1);

    // The same for a request past its expiry that the hourly job has not marked yet.
    $this->request->forceFill(['status' => 'open', 'expires_at' => now()->subMinute()])->save();

    $this->patchJson("/api/v1/requests/{$this->request->id}/replies/{$reply->id}", ['body' => 'أقدر أجيلك بكرة الصبح.'])->assertConflict();
});

it('refuses a reply to a request that closed while it was being written', function (): void {
    $this->request->forceFill(['status' => 'closed'])->save();

    expect(fn () => app(ReplyToRequest::class)->handle($this->request, $this->craftsman->user, new ReplyDraft('أقدر أجيلك خلال ساعة.', null)))
        ->toThrow(RequestNotOpen::class);

    expect($this->request->refresh()->replies_count)->toBe(0)
        ->and(DatabaseNotification::query()->count())->toBe(0);
});

it('lets any signed-in resident answer a public request, and links to their place', function (): void {
    $public = ServiceRequest::factory()->for($this->owner)->create(['area' => RequestArea::Marketplace, 'expires_at' => now()->addDays(7)]);
    $shopkeeper = User::factory()->withPhone()->create();
    $category = PlaceCategory::factory()->create();
    $shop = Place::factory()->for($shopkeeper)->published()->create(['place_category_id' => $category->id, 'name' => 'محل النور للأجهزة']);
    Place::factory()->for($shopkeeper)->create(['name' => 'محل لسه تحت المراجعة']);
    $this->actingAs($shopkeeper, 'sanctum');

    $this->postJson("/api/v1/requests/{$public->id}/replies", ['body' => 'عندي واحدة حالتها كويسة.'])
        ->assertCreated()
        ->assertJsonPath('data.replier.provider', null)
        ->assertJsonPath('data.replier.place', ['id' => $shop->id, 'name' => 'محل النور للأجهزة']);

    expect($public->refresh()->replies_count)->toBe(1);
});

it('does not link to a craftsman\'s profile that is not published', function (): void {
    $public = ServiceRequest::factory()->for($this->owner)->create(['area' => RequestArea::Other, 'expires_at' => now()->addDays(7)]);
    $pending = Provider::factory()->withTrade($this->trade)->create();
    $this->actingAs($pending->user, 'sanctum');

    $this->postJson("/api/v1/requests/{$public->id}/replies", ['body' => 'أقدر أساعدك في ده.'])
        ->assertCreated()
        ->assertJsonPath('data.replier.provider', null);
});
