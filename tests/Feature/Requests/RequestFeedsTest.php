<?php

declare(strict_types=1);

use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Requests\Actions\ExpireDueRequests;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Jobs\ExpireRequests;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Search\Enums\SearchArea;
use App\Domains\Search\Models\SearchedTerm;
use App\Domains\Services\Models\Trade;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\DatabaseNotification;

beforeEach(function (): void {
    $this->me = User::factory()->withPhone()->create();
    $this->actingAs($this->me, 'sanctum');
});

function openRequest(RequestArea $area, array $attributes = []): ServiceRequest
{
    return ServiceRequest::factory()->create([
        'area' => $area,
        'trade_id' => $area === RequestArea::Services ? Trade::factory() : null,
        'expires_at' => now()->addDays(7),
        'views_count' => 0,
        ...$attributes,
    ]);
}

it('lists the open requests matched to me, newest first, and counts each matched account\'s first view once', function (): void {
    $older = openRequest(RequestArea::Services);
    $newer = openRequest(RequestArea::Places);
    $notMine = openRequest(RequestArea::Services);
    $closed = openRequest(RequestArea::Services, ['status' => 'closed']);
    foreach ([$older, $newer, $closed] as $request) {
        RequestMatch::factory()->for($request, 'request')->for($this->me)->create();
    }
    RequestMatch::factory()->for($notMine, 'request')->create();
    RequestMatch::factory()->for($older, 'request')->create();

    $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00', 'UTC'));

    $this->getJson('/api/v1/requests/for-me')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$newer->id, $older->id])
        ->assertJsonPath('data.*.new', [true, true])
        ->assertJsonPath('data.0.my_reply', null)
        ->assertJsonPath('meta.per_page', 20);

    $this->getJson('/api/v1/requests/for-me')->assertOk()->assertJsonPath('data.*.new', [false, false]);
    $this->getJson("/api/v1/requests/{$older->id}")->assertOk();

    expect($older->refresh()->views_count)->toBe(1)
        ->and($newer->refresh()->views_count)->toBe(1)
        ->and($notMine->refresh()->views_count)->toBe(0)
        ->and($closed->refresh()->views_count)->toBe(0)
        // Invariant 4: UTC.
        ->and(RequestMatch::query()->where('user_id', $this->me->id)->where('request_id', $older->id)->sole()->seen_at?->toIso8601ZuluString())->toBe('2026-12-08T10:00:00Z')
        ->and(RequestMatch::query()->where('user_id', '!=', $this->me->id)->whereNotNull('seen_at')->count())->toBe(0);

    // Another matched account's first view counts too.
    $other = RequestMatch::query()->where('request_id', $older->id)->where('user_id', '!=', $this->me->id)->sole()->user;
    $this->actingAs($other, 'sanctum')->getJson("/api/v1/requests/{$older->id}")->assertOk();
    $this->actingAs($other, 'sanctum')->getJson('/api/v1/requests/for-me')->assertOk();

    expect($older->refresh()->views_count)->toBe(2);
});

it('does not count the owner reading their own request', function (): void {
    $mine = openRequest(RequestArea::Other, ['user_id' => $this->me->id]);

    $this->getJson("/api/v1/requests/{$mine->id}")->assertOk()->assertJsonPath('data.views_count', 0);
});

it('feeds the public areas to every signed-in resident, and never a request of a matched area', function (): void {
    $marketplace = openRequest(RequestArea::Marketplace, ['body' => 'عايز أشتري غسالة مستعملة حالتها كويسة.']);
    $district = District::factory()->create();
    $other = openRequest(RequestArea::Other, ['body' => 'حد يعرف مواعيد أتوبيس السادات للقاهرة؟', 'city_id' => $district->city_id, 'district_id' => $district->id]);
    openRequest(RequestArea::Services, ['body' => 'محتاج سباك يصلح غسالة ضروري.', 'city_id' => $district->city_id, 'district_id' => $district->id]);
    openRequest(RequestArea::Places);
    openRequest(RequestArea::RealEstate);
    openRequest(RequestArea::Marketplace, ['status' => 'closed']);
    openRequest(RequestArea::Other, ['expires_at' => now()->subMinute()]);
    RequestReply::factory()->for($marketplace, 'request')->for($this->me)->create();
    RequestReply::factory()->for($marketplace, 'request')->create(['body' => 'رد حد تاني']);

    $feed = $this->getJson('/api/v1/requests/open')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$other->id, $marketplace->id])
        ->assertJsonPath('data.1.my_reply.mine', true)
        ->assertJsonMissingPath('data.1.replies')
        ->assertJsonPath('data.0.location.exact', fn (mixed $exact): bool => $exact !== true);

    expect($feed->getContent())->not->toContain('رد حد تاني');

    $this->getJson('/api/v1/requests/open?area=marketplace')->assertJsonPath('data.*.id', [$marketplace->id]);
    $this->getJson('/api/v1/requests/open?area=services')->assertUnprocessable()->assertJsonValidationErrors('area', 'errors');
    $this->getJson("/api/v1/requests/open?district_id={$district->id}")->assertJsonPath('data.*.id', [$other->id]);
});

it('lists the requests I replied to, in every status, newest first, each with my reply only', function (): void {
    $older = openRequest(RequestArea::Marketplace);
    $closed = openRequest(RequestArea::Services, ['status' => 'closed']);
    $notAnswered = openRequest(RequestArea::Marketplace);
    $mine = openRequest(RequestArea::Other, ['user_id' => $this->me->id]);
    RequestReply::factory()->for($older, 'request')->for($this->me)->create(['body' => 'عندي غسالة حالتها ممتازة']);
    RequestReply::factory()->for($closed, 'request')->for($this->me)->create();
    RequestReply::factory()->for($older, 'request')->create(['body' => 'رد حد تاني']);
    RequestReply::factory()->for($notAnswered, 'request')->create();
    RequestReply::factory()->for($mine, 'request')->create();

    $list = $this->getJson('/api/v1/me/request-replies')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$closed->id, $older->id])
        ->assertJsonPath('data.0.status', 'closed')
        ->assertJsonPath('data.1.my_reply.body', 'عندي غسالة حالتها ممتازة')
        ->assertJsonPath('data.1.my_reply.mine', true)
        ->assertJsonPath('data.1.mine', false)
        ->assertJsonMissingPath('data.1.replies')
        ->assertJsonMissingPath('data.1.replies_count')
        ->assertJsonPath('data.1.location.exact', fn (mixed $exact): bool => $exact !== true)
        ->assertJsonPath('meta.per_page', 20);

    expect($list->getContent())->not->toContain('رد حد تاني');

    $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/me/request-replies')->assertOk()->assertJsonCount(0, 'data');
});

it('counts a reader of a public request once', function (): void {
    $request = openRequest(RequestArea::Marketplace);

    $this->getJson("/api/v1/requests/{$request->id}")->assertOk();
    $this->getJson("/api/v1/requests/{$request->id}")->assertOk();
    $this->actingAs(User::factory()->create(), 'sanctum')->getJson("/api/v1/requests/{$request->id}")->assertOk();

    expect($request->refresh()->views_count)->toBe(2);
});

it('searches the feed among its own rows only: a services request is never found', function (): void {
    $washer = openRequest(RequestArea::Marketplace, ['body' => 'عايز أشتري غسالة مستعملة حالتها كويسة.']);
    openRequest(RequestArea::Other, ['body' => 'حد يعرف مواعيد أتوبيس السادات للقاهرة؟']);
    $private = openRequest(RequestArea::Services, ['body' => 'محتاج سباك يصلح غسالة ضروري.']);
    openRequest(RequestArea::Marketplace, ['body' => 'غسالة أطباق للبيع', 'status' => 'closed']);

    $found = $this->getJson('/api/v1/requests/open?q=غساله')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$washer->id])
        ->assertJsonPath('meta.search.term', 'غساله');

    expect($found->getContent())->not->toContain($private->id, 'سباك')
        ->and(SearchedTerm::query()->sole()->only(['term', 'area', 'results_count']))->toEqual(['term' => 'غساله', 'area' => SearchArea::Requests, 'results_count' => 1]);

    $this->getJson('/api/v1/requests/open?q=سباك')->assertOk()->assertJsonCount(0, 'data');
});

it('keeps requests out of the search of everything and of its suggestions', function (): void {
    $public = openRequest(RequestArea::Marketplace, ['body' => 'عايز أشتري غسالة مستعملة حالتها كويسة.']);
    $private = openRequest(RequestArea::Services, ['body' => 'محتاج سباك يصلح غسالة ضروري.']);
    app('auth')->forgetGuards();

    $everything = $this->getJson('/api/v1/search?q=غسالة')->assertOk()->getContent();
    $suggestions = $this->getJson('/api/v1/search/suggest?q=غسالة')->assertOk()->getContent();

    expect($everything.$suggestions)->not->toContain($public->id, $private->id, 'عايز أشتري', 'محتاج سباك')
        ->and(array_keys(json_decode($everything, true)['data']))->not->toContain('requests');
});

it('expires open requests past their expiry, hourly, and a second run changes nothing', function (): void {
    $due = openRequest(RequestArea::Services, ['expires_at' => now()->subMinute()]);
    $open = openRequest(RequestArea::Services);
    $closed = openRequest(RequestArea::Other, ['status' => 'closed', 'expires_at' => now()->subDay()]);
    RequestMatch::factory()->for($due, 'request')->create();

    new ExpireRequests()->handle(app(ExpireDueRequests::class));

    expect($due->refresh()->status)->toBe(RequestStatus::Expired)
        ->and($open->refresh()->status)->toBe(RequestStatus::Open)
        ->and($closed->refresh()->status)->toBe(RequestStatus::Closed);

    $updatedAt = $due->updated_at;
    $this->travel(1)->hours();

    expect(app(ExpireDueRequests::class)->handle())->toBe(0)
        ->and($due->refresh()->updated_at->equalTo($updatedAt))->toBeTrue()
        // Nobody is told anything by the expiry (invariant 7).
        ->and(DatabaseNotification::query()->count())->toBe(0);

    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->description, 'ExpireRequests'));

    expect($event?->expression)->toBe('0 * * * *');
});

it('shows a request past its expiry as expired even before the job ran', function (): void {
    $mine = openRequest(RequestArea::Other, ['user_id' => $this->me->id, 'expires_at' => now()->subMinute()]);

    $this->getJson("/api/v1/requests/{$mine->id}")->assertOk()->assertJsonPath('data.status', 'expired');
});
