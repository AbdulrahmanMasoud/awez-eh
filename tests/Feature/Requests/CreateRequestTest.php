<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\StoreUpload;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Requests\Actions\CreateRequest;
use App\Domains\Requests\Data\NewRequest;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Exceptions\TooManyNewRequests;
use App\Domains\Requests\Exceptions\TooManyOpenRequests;
use App\Domains\Requests\Jobs\MatchRequestToAdvertisers;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Settings\RequestsSettings;
use App\Domains\Services\Models\Trade;
use App\Support\Geo\Point;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    Queue::fake();
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create();
    $this->trade = Trade::factory()->create();
    $this->resident = User::factory()->withPhone()->create();
    $this->actingAs($this->resident, 'sanctum');
});

function plumberRequest(array $overrides = []): array
{
    return [
        'area' => 'services',
        'trade_id' => test()->trade->id,
        'body' => 'محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.',
        'district_id' => test()->district->id,
        ...$overrides,
    ];
}

it('refuses an area that is not one word, as any other invalid value', function (mixed $area): void {
    $this->postJson('/api/v1/requests', plumberRequest(['area' => $area]))->assertUnprocessable()->assertJsonValidationErrors('area', 'errors');
})->with(['a list' => [['other']], 'a number' => [7], 'a map' => [['area' => 'other']]]);

it('writes a request that is open at once, expires in 7 days and is queued for matching by its id', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));

    $response = $this->postJson('/api/v1/requests', plumberRequest(['budget' => '500.50', 'lat' => 30.3705, 'lng' => 30.5085]))
        ->assertCreated()
        ->assertJsonPath('data.area', 'services')
        ->assertJsonPath('data.trade.id', $this->trade->id)
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.budget', ['amount' => '500.50', 'currency' => 'EGP'])
        ->assertJsonPath('data.expires_at', '2026-12-15T09:00:00Z')
        ->assertJsonPath('data.location', ['lat' => 30.3705, 'lng' => 30.5085, 'exact' => true])
        ->assertJsonPath('data.mine', true)
        ->assertJsonPath('data.replies_count', 0)
        ->assertJsonPath('data.allowed_actions', ['close']);

    $request = ServiceRequest::query()->sole();

    expect($request->id)->toBe($response->json('data.id'))
        ->and($request->user_id)->toBe($this->resident->id)
        ->and($request->city_id)->toBe($this->city->id)
        ->and($request->status)->toBe(RequestStatus::Open)
        // Invariant 3: piasters in a bigint, never a float.
        ->and($request->budget?->isEqualTo(Money::of('500.50', 'EGP')))->toBeTrue()
        ->and($request->getRawOriginal('budget'))->toBe(50050)
        // Invariant 4: UTC.
        ->and($request->expires_at->toIso8601ZuluString())->toBe('2026-12-15T09:00:00Z')
        // Invariant 6: normalized for search.
        ->and($request->search_text)->toContain('سباك');

    Queue::assertPushed(MatchRequestToAdvertisers::class, fn (MatchRequestToAdvertisers $job): bool => $job->requestId === $request->id && $job->widen === 1);
});

it('takes a pin without a district, and finds the city from the pin', function (): void {
    $far = City::factory()->create(['center' => new Point(31.2, 29.9)]);
    $this->city->update(['center' => new Point(30.3811, 30.5266)]);

    $this->postJson('/api/v1/requests', plumberRequest(['district_id' => null, 'lat' => 30.37, 'lng' => 30.51]))->assertCreated();

    expect(ServiceRequest::query()->sole()->city_id)->toBe($this->city->id)->not->toBe($far->id);
});

it('queues no matching for the public areas: nobody is told', function (string $area): void {
    $this->postJson('/api/v1/requests', ['area' => $area, 'body' => 'عايز أشتري غسالة مستعملة حالتها كويسة.', 'district_id' => $this->district->id])
        ->assertCreated()
        ->assertJsonPath('data.trade', null);

    Queue::assertNothingPushed();
})->with(['marketplace', 'other']);

it('attaches up to 3 of the resident\'s own uploads as photos', function (): void {
    $uploads = array_map(fn (): string => app(StoreUpload::class)->handle($this->resident, Images::file(Images::jpeg()))->id, range(1, 4));

    $this->postJson('/api/v1/requests', plumberRequest(['photos' => $uploads]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'too_many_files')
        ->assertJsonPath('errors.limit', 3);

    expect(ServiceRequest::query()->count())->toBe(0);

    $this->postJson('/api/v1/requests', plumberRequest(['photos' => array_slice($uploads, 0, 3)]))
        ->assertCreated()
        ->assertJsonCount(3, 'data.photos');

    $stranger = app(StoreUpload::class)->handle(User::factory()->create(), Images::file(Images::jpeg()))->id;

    $this->postJson('/api/v1/requests', plumberRequest(['photos' => [$stranger]]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'upload_not_available');
});

it('needs a confirmed phone number', function (): void {
    $this->actingAs(User::factory()->create(), 'sanctum');

    $this->postJson('/api/v1/requests', plumberRequest())->assertForbidden()->assertJsonPath('code', 'phone_required');

    expect(ServiceRequest::query()->count())->toBe(0);
});

it('needs a sign-in', function (): void {
    app('auth')->forgetGuards();

    $this->postJson('/api/v1/requests', plumberRequest())->assertUnauthorized();
    $this->getJson('/api/v1/me/requests')->assertUnauthorized();
    $this->getJson('/api/v1/me/request-replies')->assertUnauthorized();
    $this->getJson('/api/v1/requests/for-me')->assertUnauthorized();
    $this->getJson('/api/v1/requests/open')->assertUnauthorized();
});

it('refuses a request that is not well formed', function (array $overrides, string $field): void {
    $this->postJson('/api/v1/requests', plumberRequest($overrides))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors($field, 'errors');

    expect(ServiceRequest::query()->count())->toBe(0);
})->with([
    'no area' => [['area' => null], 'area'],
    'an unknown area' => [['area' => 'cars'], 'area'],
    'services without a trade' => [['trade_id' => null], 'trade_id'],
    'an unknown trade' => [['trade_id' => '019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'], 'trade_id'],
    'a trade outside services' => [['area' => 'marketplace'], 'trade_id'],
    'places without a category' => [['area' => 'places', 'trade_id' => null], 'place_category_id'],
    'a short body' => [['body' => 'سباك'], 'body'],
    'a body of 1001 characters' => [['body' => str_repeat('س', 1001)], 'body'],
    'neither a district nor a pin' => [['district_id' => null], 'district_id'],
    'half a pin' => [['lat' => 30.37], 'lng'],
    'a budget of zero' => [['budget' => '0'], 'budget'],
    'a budget with three decimals' => [['budget' => '10.555'], 'budget'],
]);

it('refuses a category outside places and an inactive trade', function (): void {
    $category = PlaceCategory::factory()->create();
    $inactive = Trade::factory()->create(['is_active' => false]);

    $this->postJson('/api/v1/requests', plumberRequest(['place_category_id' => $category->id]))->assertJsonValidationErrors('place_category_id', 'errors');
    $this->postJson('/api/v1/requests', plumberRequest(['trade_id' => $inactive->id]))->assertJsonValidationErrors('trade_id', 'errors');
    $this->postJson('/api/v1/requests', ['area' => 'places', 'place_category_id' => $category->id, 'body' => 'عايز مطعم بيوصل مشويات للمنطقة الصناعية.', 'district_id' => $this->district->id])->assertCreated();
});

it('refuses a phone number or a link in the body, in Arabic, and says which', function (string $body, string $message): void {
    $this->postJson('/api/v1/requests', plumberRequest(['body' => $body]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonPath('errors.body.0', $message);

    expect(ServiceRequest::query()->count())->toBe(0);
})->with([
    'ASCII digits' => ['محتاج سباك ضروري كلمني على 01012345678', 'متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات.'],
    'ASCII digits, spaced' => ['محتاج سباك ضروري كلمني على 010 1234 5678', 'متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات.'],
    'Eastern Arabic digits' => ['محتاج سباك ضروري كلمني على ٠١٠١٢٣٤٥٦٧٨', 'متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات.'],
    'Eastern Arabic digits, spaced' => ['محتاج سباك ضروري كلمني على ٠١٠ ١٢٣٤ ٥٦٧٨', 'متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات.'],
    'a link' => ['محتاج سباك ضروري شوف الصور https://example.com/a', 'متكتبش لينك أو إيميل هنا. التواصل بيكون من الملف أو من الشات.'],
    'a bare domain' => ['محتاج سباك ضروري ابعتلي على wa.me/someone', 'متكتبش لينك أو إيميل هنا. التواصل بيكون من الملف أو من الشات.'],
]);

it('says the same in English when asked', function (): void {
    $this->postJson('/api/v1/requests', plumberRequest(['body' => 'Need a plumber, call 01012345678']), ['Accept-Language' => 'en'])
        ->assertJsonPath('errors.body.0', 'Do not write a phone number here. You can reach whoever replies through their profile or the chat.');
});

it('lets a budget and other numbers through the filter', function (): void {
    $this->postJson('/api/v1/requests', plumberRequest(['body' => 'محتاج سباك يغير 3 خلاطات، الميزانية لحد ٢٥٠٠ جنيه، شقة 120 متر']))->assertCreated();
});

it('allows 3 open requests per account: closed and expired ones do not count', function (): void {
    ServiceRequest::factory()->for($this->resident)->recycle($this->city)->count(2)->create(['created_at' => now()->subDays(3)]);
    ServiceRequest::factory()->for($this->resident)->recycle($this->city)->closed()->create(['created_at' => now()->subDays(3)]);
    ServiceRequest::factory()->for($this->resident)->recycle($this->city)->create(['created_at' => now()->subDays(3), 'expires_at' => now()->subMinute()]);
    ServiceRequest::factory()->recycle($this->city)->count(4)->create();

    $this->postJson('/api/v1/requests', plumberRequest())->assertCreated();
    $this->postJson('/api/v1/requests', plumberRequest())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'too_many_open_requests')
        ->assertJsonPath('errors.limit', 3)
        ->assertJsonPath('message', 'عندك أقصى عدد طلبات مفتوحة. اقفل طلب قديم الأول.');

    expect($this->resident->serviceRequests()->count())->toBe(5);
});

it('allows 5 new requests in 24 hours, rolling', function (): void {
    ServiceRequest::factory()->for($this->resident)->recycle($this->city)->closed()->count(4)->create(['created_at' => now()->subHours(23)]);
    ServiceRequest::factory()->for($this->resident)->recycle($this->city)->closed()->create(['created_at' => now()->subHours(25)]);

    $this->postJson('/api/v1/requests', plumberRequest())->assertCreated();
    $this->postJson('/api/v1/requests', plumberRequest())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'too_many_new_requests')
        ->assertJsonPath('errors.limit', 5);

    $this->travel(2)->hours();

    $this->postJson('/api/v1/requests', plumberRequest())->assertCreated();
});

it('reads the limits and the duration from the settings an admin tunes', function (): void {
    RequestsSettings::fake(['expires_after_days' => 2, 'open_requests_per_account' => 1, 'new_requests_per_day' => 2, 'match_radius_km' => 5]);
    $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00:00', 'UTC'));
    $data = new NewRequest(RequestArea::Other, null, null, 'حد يعرف مواعيد أتوبيس السادات للقاهرة؟', null, $this->district->id, null, []);

    $first = app(CreateRequest::class)->handle($this->resident, $data);

    expect($first->expires_at->toIso8601ZuluString())->toBe('2026-12-10T09:00:00Z')
        ->and(fn () => app(CreateRequest::class)->handle($this->resident, $data))->toThrow(TooManyOpenRequests::class);

    $first->forceFill(['status' => RequestStatus::Closed])->save();
    app(CreateRequest::class)->handle($this->resident, $data)->forceFill(['status' => RequestStatus::Closed])->save();

    expect(fn () => app(CreateRequest::class)->handle($this->resident, $data))->toThrow(TooManyNewRequests::class);
});
