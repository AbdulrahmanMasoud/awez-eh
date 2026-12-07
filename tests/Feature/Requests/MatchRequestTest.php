<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Actions\MatchRequest;
use App\Domains\Requests\Enums\MatchReason;
use App\Domains\Requests\Enums\RequestArea;
use App\Domains\Requests\Jobs\MatchRequestToAdvertisers;
use App\Domains\Requests\Models\RequestMatch;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Requests\Notifications\NewMatchingRequest;
use App\Domains\Requests\Settings\RequestsSettings;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Support\Geo\Point;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

// The request's pin, and points a known distance north of it (0.009 degrees of latitude is 1 km).
const PIN_LATITUDE = 30.3700;
const PIN_LONGITUDE = 30.5100;

function north(float $kilometres): Point
{
    return new Point(PIN_LATITUDE + $kilometres * 0.009, PIN_LONGITUDE);
}

beforeEach(function (): void {
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create();
    $this->otherDistrict = District::factory()->for($this->city)->create();
    $this->resident = User::factory()->withPhone()->create();
});

function craftsmanAt(Trade $trade, Point $at, int $radiusMeters, array $attributes = []): Provider
{
    return Provider::factory()->recycle(test()->city)->published()->withTrade($trade)->create([
        'location' => $at, 'service_radius_m' => $radiusMeters, 'district_id' => test()->otherDistrict->id, ...$attributes,
    ]);
}

function requestFor(RequestArea $area, array $attributes = []): ServiceRequest
{
    return ServiceRequest::factory()->for(test()->resident)->recycle(test()->city)->create([
        'area' => $area, 'location' => north(0), 'district_id' => test()->district->id, 'expires_at' => now()->addDays(7), ...$attributes,
    ]);
}

/**
 * @return list<string>
 */
function matchedUsers(ServiceRequest $request): array
{
    return $request->matches()->orderBy('user_id')->pluck('user_id')->all();
}

/**
 * @param  list<Provider|Place|Property>  $owned
 * @return list<string>
 */
function ownersOf(array $owned): array
{
    $ids = array_map(fn (Provider|Place|Property $row): string => (string) $row->user_id, $owned);
    sort($ids);

    return $ids;
}

it('matches a services request to published craftsmen of the trade whose own radius reaches its pin', function (): void {
    $plumbing = Trade::factory()->create();
    $electricity = Trade::factory()->create();

    $near = craftsmanAt($plumbing, north(2), 3000);
    $farButReaches = craftsmanAt($plumbing, north(9), 10000);
    $justShort = craftsmanAt($plumbing, north(4), 3000);
    $otherTrade = craftsmanAt($electricity, north(1), 10000);
    $pending = Provider::factory()->recycle($this->city)->withTrade($plumbing)->create(['location' => north(1), 'service_radius_m' => 10000]);
    $paused = Provider::factory()->recycle($this->city)->inStatus(ContentStatus::Paused)->withTrade($plumbing)->create(['location' => north(1), 'service_radius_m' => 10000]);
    $suspended = craftsmanAt($plumbing, north(1), 10000, ['user_id' => User::factory()->suspended()]);
    $own = craftsmanAt($plumbing, north(1), 10000, ['user_id' => $this->resident->id]);

    $request = requestFor(RequestArea::Services, ['trade_id' => $plumbing->id]);

    expect(app(MatchRequest::class)->handle($request->id))->toBe(2)
        ->and(matchedUsers($request))->toBe(ownersOf([$near, $farButReaches]))
        ->and($request->matches()->pluck('reason')->unique()->all())->toBe([MatchReason::Provider])
        ->and(matchedUsers($request))->not->toContain($justShort->user_id, $otherTrade->user_id, $pending->user_id, $paused->user_id, $suspended->user_id, $own->user_id);
});

it('measures from the district\'s centre when the request has no pin', function (): void {
    $plumbing = Trade::factory()->create();
    $this->district->update(['center' => north(0)]);
    $reaches = craftsmanAt($plumbing, north(2), 3000);
    craftsmanAt($plumbing, north(5), 3000);

    $request = requestFor(RequestArea::Services, ['trade_id' => $plumbing->id, 'location' => null]);
    app(MatchRequest::class)->handle($request->id);

    expect(matchedUsers($request))->toBe([$reaches->user_id]);
});

it('falls back to the craftsmen based in the district when there is no pin and no centre', function (): void {
    $plumbing = Trade::factory()->create();
    $based = craftsmanAt($plumbing, north(20), 1000, ['district_id' => $this->district->id]);
    craftsmanAt($plumbing, north(1), 30000);

    $request = requestFor(RequestArea::Services, ['trade_id' => $plumbing->id, 'location' => null]);
    app(MatchRequest::class)->handle($request->id);

    expect(matchedUsers($request))->toBe([$based->user_id]);
});

it('matches a places request to owners of published places of the category or its children, in the district or within 5 km', function (): void {
    $food = PlaceCategory::factory()->create();
    $grills = PlaceCategory::factory()->create(['parent_id' => $food->id]);
    $pharmacies = PlaceCategory::factory()->create();
    $place = fn (array $attributes): Place => Place::factory()->recycle($this->city)->published()->create([
        'place_category_id' => $food->id, 'district_id' => $this->otherDistrict->id, 'location' => north(3), ...$attributes,
    ]);

    $near = $place([]);
    $child = $place(['place_category_id' => $grills->id, 'location' => north(4.5)]);
    $sameDistrictFar = $place(['district_id' => $this->district->id, 'location' => north(12)]);
    $tooFar = $place(['location' => north(6)]);
    $otherCategory = $place(['place_category_id' => $pharmacies->id]);
    $unclaimed = Place::factory()->recycle($this->city)->published()->unclaimed()->create(['place_category_id' => $food->id, 'location' => north(1)]);
    $pending = Place::factory()->recycle($this->city)->create(['place_category_id' => $food->id, 'location' => north(1)]);
    // One account with two places that match is told once.
    $second = $place(['user_id' => $near->user_id, 'location' => north(1)]);

    $request = requestFor(RequestArea::Places, ['place_category_id' => $food->id]);

    expect(app(MatchRequest::class)->handle($request->id))->toBe(3)
        ->and(matchedUsers($request))->toBe(ownersOf([$near, $child, $sameDistrictFar]))
        ->and($request->matches()->pluck('reason')->unique()->all())->toBe([MatchReason::Place])
        ->and(matchedUsers($request))->not->toContain($tooFar->user_id, $otherCategory->user_id, $pending->user_id)
        ->and($second->user_id)->toBe($near->user_id)
        ->and($unclaimed->user_id)->toBeNull();
});

it('matches a request with only a pin by distance alone', function (): void {
    $food = PlaceCategory::factory()->create();
    $near = Place::factory()->recycle($this->city)->published()->create(['place_category_id' => $food->id, 'district_id' => $this->otherDistrict->id, 'location' => north(2)]);
    $far = Place::factory()->recycle($this->city)->published()->create(['place_category_id' => $food->id, 'district_id' => $this->otherDistrict->id, 'location' => north(20)]);

    $request = requestFor(RequestArea::Places, ['place_category_id' => $food->id, 'district_id' => null]);
    app(MatchRequest::class)->handle($request->id);

    expect(matchedUsers($request))->toBe([$near->user_id])
        ->and(matchedUsers($request))->not->toContain($far->user_id);
});

it('reads the places radius from the settings', function (): void {
    RequestsSettings::fake(['expires_after_days' => 7, 'open_requests_per_account' => 3, 'new_requests_per_day' => 5, 'match_radius_km' => 7]);
    $food = PlaceCategory::factory()->create();
    $place = Place::factory()->recycle($this->city)->published()->create(['place_category_id' => $food->id, 'district_id' => $this->otherDistrict->id, 'location' => north(6)]);

    $request = requestFor(RequestArea::Places, ['place_category_id' => $food->id]);
    app(MatchRequest::class)->handle($request->id);

    expect(matchedUsers($request))->toBe([$place->user_id]);
});

it('matches a real-estate request to owners of published properties the platform does not broker, of the purpose the body names', function (): void {
    $property = fn (array $attributes = []): Property => Property::factory()->recycle($this->city)->published()->create([
        'purpose' => PropertyPurpose::Rent, 'rent_period' => 'monthly', 'district_id' => $this->district->id, 'location' => north(1), 'brokered' => false, ...$attributes,
    ]);

    $forRent = $property();
    $nearOtherDistrict = $property(['district_id' => $this->otherDistrict->id, 'location' => north(4)]);
    $forSale = $property(['purpose' => PropertyPurpose::Sale, 'rent_period' => null]);
    $brokered = Property::factory()->recycle($this->city)->published()->brokered()->forRent()->create(['district_id' => $this->district->id, 'location' => north(1)]);
    $farOtherDistrict = $property(['district_id' => $this->otherDistrict->id, 'location' => north(8)]);
    $draft = Property::factory()->recycle($this->city)->inStatus(ContentStatus::Draft)->forRent()->create(['district_id' => $this->district->id, 'location' => north(1), 'brokered' => false]);

    $rent = requestFor(RequestArea::RealEstate, ['body' => 'عايز شقة إيجار ٢ غرف قريبة من الجامعة']);
    $any = requestFor(RequestArea::RealEstate, ['body' => 'محتاج شقة ٣ غرف قريبة من المدارس']);

    app(MatchRequest::class)->handle($rent->id);
    app(MatchRequest::class)->handle($any->id);

    expect(matchedUsers($rent))->toBe(ownersOf([$forRent, $nearOtherDistrict]))
        ->and($rent->matches()->pluck('reason')->unique()->all())->toBe([MatchReason::Property])
        ->and(matchedUsers($any))->toBe(ownersOf([$forRent, $nearOtherDistrict, $forSale]))
        // Invariant 2: a brokered property's owner is never sent a buyer.
        ->and(matchedUsers($any))->not->toContain($brokered->user_id, $farOtherDistrict->user_id, $draft->user_id);
});

it('matches nobody for the public areas', function (RequestArea $area): void {
    $trade = Trade::factory()->create();
    craftsmanAt($trade, north(1), 10000);
    Place::factory()->recycle($this->city)->published()->create(['location' => north(1), 'district_id' => $this->district->id]);

    $request = requestFor($area);

    expect(app(MatchRequest::class)->handle($request->id))->toBe(0)
        ->and(RequestMatch::query()->count())->toBe(0)
        ->and(DatabaseNotification::query()->count())->toBe(0);
})->with([RequestArea::Marketplace, RequestArea::Other]);

it('tells each matched account once by a database notification, however often the job runs (invariant 7)', function (): void {
    $plumbing = Trade::factory()->create();
    $first = craftsmanAt($plumbing, north(1), 5000);
    $second = craftsmanAt($plumbing, north(2), 5000);
    $request = requestFor(RequestArea::Services, ['trade_id' => $plumbing->id, 'body' => 'محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.']);

    new MatchRequestToAdvertisers($request->id)->handle(app(MatchRequest::class));
    new MatchRequestToAdvertisers($request->id)->handle(app(MatchRequest::class));
    expect(app(MatchRequest::class)->handle($request->id))->toBe(0);

    expect(RequestMatch::query()->count())->toBe(2)
        ->and(RequestMatch::query()->whereNull('notified_at')->count())->toBe(0)
        ->and(DatabaseNotification::query()->count())->toBe(2)
        ->and($first->user->notifications()->count())->toBe(1)
        ->and($second->user->notifications()->count())->toBe(1);

    $notification = $first->user->notifications()->sole();

    expect($notification->type)->toBe(NewMatchingRequest::class)
        ->and($notification->data)->toMatchArray([
            'type' => 'request_matched',
            'request_id' => $request->id,
            'area' => 'services',
            'title' => 'طلب جديد يناسبك',
            'body' => 'محتاج سباك ضروري النهاردة، فيه تسريب في الحمام.',
        ]);
});

it('tells a match that was stored but not told yet, and never one already told', function (): void {
    $plumbing = Trade::factory()->create();
    $told = craftsmanAt($plumbing, north(1), 5000);
    $waiting = craftsmanAt($plumbing, north(2), 5000);
    $request = requestFor(RequestArea::Services, ['trade_id' => $plumbing->id]);
    // A run that stopped between storing the matches and telling the second one.
    RequestMatch::factory()->for($request, 'request')->for($told->user)->create(['notified_at' => now()]);
    RequestMatch::factory()->for($request, 'request')->for($waiting->user)->create(['notified_at' => null]);

    expect(app(MatchRequest::class)->handle($request->id))->toBe(1)
        ->and($told->user->notifications()->count())->toBe(0)
        ->and($waiting->user->notifications()->count())->toBe(1);
});

it('refuses a second row for one request and account in the database', function (): void {
    $match = RequestMatch::factory()->create();

    expect(fn () => DB::transaction(fn () => RequestMatch::factory()->create(['request_id' => $match->request_id, 'user_id' => $match->user_id])))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('adds only who is new when the matching runs again at twice the radius', function (): void {
    $plumbing = Trade::factory()->create();
    $reaches = craftsmanAt($plumbing, north(2), 3000);
    $justShort = craftsmanAt($plumbing, north(5), 3000);
    $stillTooFar = craftsmanAt($plumbing, north(7), 3000);
    $request = requestFor(RequestArea::Services, ['trade_id' => $plumbing->id]);

    app(MatchRequest::class)->handle($request->id);
    expect(matchedUsers($request))->toBe([$reaches->user_id]);

    expect(app(MatchRequest::class)->handle($request->id, 2))->toBe(1)
        ->and(matchedUsers($request))->toBe(ownersOf([$reaches, $justShort]))
        ->and($reaches->user->notifications()->count())->toBe(1)
        ->and($justShort->user->notifications()->count())->toBe(1)
        ->and($stillTooFar->user->notifications()->count())->toBe(0);
});

it('tells nobody of a request that closed or expired before the job ran, or that is gone', function (): void {
    $plumbing = Trade::factory()->create();
    craftsmanAt($plumbing, north(1), 5000);
    $closed = requestFor(RequestArea::Services, ['trade_id' => $plumbing->id, 'status' => 'closed']);
    $expired = requestFor(RequestArea::Services, ['trade_id' => $plumbing->id, 'expires_at' => now()->subMinute()]);

    expect(app(MatchRequest::class)->handle($closed->id))->toBe(0)
        ->and(app(MatchRequest::class)->handle($expired->id))->toBe(0)
        ->and(app(MatchRequest::class)->handle('019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'))->toBe(0)
        ->and(RequestMatch::query()->count())->toBe(0);
});

it('is a queued job that takes ids, unique per request and width', function (): void {
    $job = new MatchRequestToAdvertisers('019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01', 2);

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->uniqueId())->toBe('019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01:2')
        ->and(get_object_vars($job)['requestId'])->toBeString();
});

it('measures every distance in PostGIS: one insert-select, no rows read into PHP to compare', function (): void {
    $plumbing = Trade::factory()->create();
    foreach (range(1, 5) as $kilometres) {
        craftsmanAt($plumbing, north($kilometres), 3000);
    }
    $request = requestFor(RequestArea::Services, ['trade_id' => $plumbing->id]);

    DB::enableQueryLog();
    app(MatchRequest::class)->handle($request->id);
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    $insert = array_values(array_filter($queries, fn (string $sql): bool => str_starts_with($sql, 'insert into "request_matches"')));

    expect($insert)->toHaveCount(1)
        ->and($insert[0])->toContain('ST_DWithin', 'providers.service_radius_m', 'on conflict do nothing')
        ->and(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from "providers"') && ! str_starts_with($sql, 'insert')))->toBe([]);
});
