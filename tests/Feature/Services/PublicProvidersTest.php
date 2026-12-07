<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Models\Media;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Services\Actions\ShowServicesOptions;
use App\Domains\Services\Enums\PriceUnit;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\ProviderPrice;
use App\Domains\Services\Models\Trade;
use App\Domains\Services\Support\ProviderRating;
use App\Support\Geo\Point;
use Brick\Money\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create(['name_ar' => 'الحي الثاني']);
    $this->plumber = Trade::factory()->create(['name_ar' => 'سباك', 'name_en' => 'Plumber', 'slug' => 'plumber', 'icon' => 'wrench', 'sort_order' => 1]);
    $this->centre = new Point(30.3705, 30.5085);
});

/**
 * A published craftsman in the test city.
 *
 * @param  array<string, mixed>  $attributes
 */
function craftsman(array $attributes = [], ?Trade $trade = null): Provider
{
    return Provider::factory()
        ->recycle(test()->city)
        ->recycle(test()->district)
        ->withTrade($trade ?? test()->plumber)
        ->published()
        ->create(['location' => test()->centre, ...$attributes]);
}

/**
 * @return list<string> the ids GET /providers answers with, in order
 */
function listedCraftsmen(string $query = ''): array
{
    return test()->getJson('/api/v1/providers'.($query === '' ? '' : "?{$query}"))->assertOk()->json('data.*.id');
}

it('lists published craftsmen only', function (): void {
    $published = craftsman();

    foreach ([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected, ContentStatus::Archived] as $status) {
        Provider::factory()->recycle($this->city)->recycle($this->district)->withTrade($this->plumber)->inStatus($status)->create();
    }

    expect(listedCraftsmen())->toBe([$published->id]);
});

it('shows a craftsman as residents see them: trades, money as text, the pin rounded, nothing of the account', function (): void {
    $owner = User::factory()->withPhone('01012345678')->create(['name' => 'محمود عبد الله', 'email' => 'mahmoud@example.com']);
    $electrician = Trade::factory()->create(['name_ar' => 'كهربائي', 'slug' => 'electrician', 'icon' => 'zap', 'sort_order' => 0]);
    $provider = craftsman([
        'user_id' => $owner->id, 'display_name' => 'الأسطى محمود السباك', 'bio' => 'شغل نضيف.',
        'location' => new Point(30.370512, 30.508537), 'service_radius_m' => 12_000, 'years_experience' => 12,
        'rating_sum' => 106, 'rating_count' => 23, 'jobs_done' => 41,
    ]);
    $provider->trades()->attach($electrician, ['is_primary' => false]);
    ProviderPrice::factory()->for($provider)->create(['label' => 'تغيير خلاط', 'price_from' => Money::of('150.50', 'EGP'), 'price_to' => Money::of('250.75', 'EGP'), 'unit' => PriceUnit::Job, 'sort_order' => 2]);
    ProviderPrice::factory()->for($provider)->create(['label' => 'المعاينة', 'price_from' => Money::of(100, 'EGP'), 'unit' => PriceUnit::Visit, 'sort_order' => 1]);
    $provider->forceFill(['verification' => 'verified', 'verified_at' => now()])->save();

    $response = $this->getJson("/api/v1/providers/{$provider->id}")->assertOk();

    $response->assertJsonPath('data.id', $provider->id)
        ->assertJsonPath('data.display_name', 'الأسطى محمود السباك')
        ->assertJsonPath('data.bio', 'شغل نضيف.')
        // The primary trade first, whatever the trades' own order.
        ->assertJsonPath('data.trades', [
            ['id' => $this->plumber->id, 'slug' => 'plumber', 'name' => 'سباك', 'icon' => 'wrench', 'is_primary' => true],
            ['id' => $electrician->id, 'slug' => 'electrician', 'name' => 'كهربائي', 'icon' => 'zap', 'is_primary' => false],
        ])
        ->assertJsonPath('data.prices.0.label', 'المعاينة')
        ->assertJsonPath('data.prices.0.price_from', ['amount' => '100.00', 'currency' => 'EGP'])
        ->assertJsonPath('data.prices.0.price_to', null)
        ->assertJsonPath('data.prices.0.unit', 'visit')
        ->assertJsonPath('data.prices.1.price_from', ['amount' => '150.50', 'currency' => 'EGP'])
        ->assertJsonPath('data.prices.1.price_to', ['amount' => '250.75', 'currency' => 'EGP'])
        ->assertJsonPath('data.district', ['id' => $this->district->id, 'name' => 'الحي الثاني'])
        ->assertJsonPath('data.location', ['lat' => 30.371, 'lng' => 30.509, 'exact' => false])
        ->assertJsonPath('data.service_radius_km', 12)
        ->assertJsonPath('data.years_experience', 12)
        ->assertJsonPath('data.verified', true)
        ->assertJsonPath('data.rating', ['average' => '4.6', 'count' => 23])
        ->assertJsonPath('data.jobs_done', 41)
        ->assertJsonPath('data.avatar', null)
        ->assertJsonPath('data.work_photos', [])
        ->assertJsonPath('data.member_since', $owner->created_at?->toDateString())
        ->assertJsonMissingPath('data.status')
        ->assertJsonMissingPath('data.verification')
        // The account's id is what blocking and reporting take (DECISIONS 157).
        ->assertJsonPath('data.user_id', $owner->id);

    $body = $response->getContent();

    foreach (['mahmoud@example.com', 'محمود عبد الله', '01012345678', '1012345678', '30.370512', '30.508537'] as $private) {
        expect($body)->not->toContain($private);
    }
});

it('writes names in the language asked for', function (): void {
    $provider = craftsman();

    $this->getJson("/api/v1/providers/{$provider->id}", ['Accept-Language' => 'en'])->assertJsonPath('data.trades.0.name', 'Plumber');
});

it('shows the work photos in their order, and never the images of a verification request', function (): void {
    $provider = craftsman();
    $second = Media::factory()->for($provider, 'model')->create(['collection_name' => Provider::WORK, 'order_column' => 2]);
    $first = Media::factory()->for($provider, 'model')->create(['collection_name' => Provider::WORK, 'order_column' => 1]);
    $avatar = Media::factory()->for($provider, 'model')->create(['collection_name' => Provider::AVATAR]);
    $id = Media::factory()->for($provider, 'model')->create(['collection_name' => Provider::VERIFICATION_DOCUMENTS]);

    $response = $this->getJson("/api/v1/providers/{$provider->id}")->assertOk()
        ->assertJsonPath('data.work_photos.0.id', $first->id)
        ->assertJsonPath('data.work_photos.1.id', $second->id)
        ->assertJsonCount(2, 'data.work_photos')
        ->assertJsonPath('data.avatar.id', $avatar->id);

    expect($response->getContent())->not->toContain($id->id);
    expect($this->getJson('/api/v1/providers')->getContent())->not->toContain($id->id);
});

it('answers 404 for a craftsman who is not published, and for an id that is not one', function (ContentStatus $status): void {
    $provider = Provider::factory()->inStatus($status)->create();

    $this->getJson("/api/v1/providers/{$provider->id}")->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->getJson('/api/v1/providers/not-an-id')->assertNotFound();
})->with([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected, ContentStatus::Archived]);

it('shows a craftsman their own unpublished profile through the public route, with the exact pin', function (): void {
    $owner = User::factory()->withPhone()->create();
    $provider = Provider::factory()->for($owner)->inStatus(ContentStatus::PendingReview)->create(['location' => new Point(30.370512, 30.508537)]);
    Sanctum::actingAs($owner);

    $this->getJson("/api/v1/providers/{$provider->id}")->assertOk()
        ->assertJsonPath('data.location', ['lat' => 30.370512, 'lng' => 30.508537, 'exact' => true]);
});

it('pages by cursor, 20 at a time, without repeating or missing anyone', function (): void {
    $ids = [];

    foreach (range(1, 45) as $index) {
        $ids[] = craftsman(['rating_sum' => $index % 6 * 4, 'rating_count' => $index % 6])->id;
    }

    $seen = [];
    $cursor = null;

    do {
        $page = $this->getJson('/api/v1/providers'.($cursor === null ? '' : "?cursor={$cursor}"))->assertOk();
        $seen = [...$seen, ...$page->json('data.*.id')];
        $cursor = $page->json('meta.next_cursor');
    } while ($cursor !== null);

    expect($page->json('meta.per_page'))->toBe(20)
        ->and($seen)->toHaveCount(45)
        ->and(array_unique($seen))->toHaveCount(45)
        ->and(array_diff($ids, $seen))->toBe([]);
});

it('filters by trades: a craftsman with any of them, primary or not', function (): void {
    $electrician = Trade::factory()->create();
    $painter = Trade::factory()->create();
    $plumber = craftsman();
    $sparky = craftsman([], $electrician);
    $both = craftsman();
    $both->trades()->attach($electrician, ['is_primary' => false]);
    craftsman([], $painter);

    expect(listedCraftsmen("trade_id[]={$electrician->id}&sort=newest"))->toBe([$both->id, $sparky->id])
        ->and(listedCraftsmen("trade_id[]={$this->plumber->id}&trade_id[]={$electrician->id}&sort=newest"))->toBe([$both->id, $sparky->id, $plumber->id])
        ->and(listedCraftsmen('trade_id[]=019ac0d2-4b1e-7c3a-8f21-5d6e7a8b9c01'))->toBe([]);
});

it('filters by district and by the verified badge', function (): void {
    $elsewhere = District::factory()->for($this->city)->create();
    $here = craftsman();
    $there = craftsman(['district_id' => $elsewhere->id]);
    $verified = Provider::factory()->recycle($this->city)->recycle($this->district)->withTrade($this->plumber)->published()->verified()->create(['location' => $this->centre]);
    $asked = Provider::factory()->recycle($this->city)->recycle($this->district)->withTrade($this->plumber)->published()->verificationPending()->create(['location' => $this->centre]);

    expect(listedCraftsmen("district_id={$elsewhere->id}"))->toBe([$there->id])
        ->and(listedCraftsmen('verified=true'))->toBe([$verified->id])
        ->and(listedCraftsmen('verified=1'))->toBe([$verified->id])
        ->and(listedCraftsmen('verified=false&sort=newest'))->toBe([$asked->id, $there->id, $here->id]);
});

it('keeps, near a point, the craftsmen whose own radius reaches it', function (): void {
    // About 5.55 km north of the point asked for.
    $reaches = craftsman(['location' => new Point(30.4205, 30.5085), 'service_radius_m' => 6_000]);
    $tooFar = craftsman(['location' => new Point(30.4205, 30.5085), 'service_radius_m' => 5_000]);
    $here = craftsman(['service_radius_m' => 1_000]);
    // 33 km away: nobody's radius goes past 30 km.
    $beyond = craftsman(['location' => new Point(30.6705, 30.5085), 'service_radius_m' => 30_000]);

    $near = listedCraftsmen('lat=30.3705&lng=30.5085&sort=newest');

    expect($near)->toBe([$here->id, $reaches->id])
        ->and($near)->not->toContain($tooFar->id, $beyond->id);
});

it('orders by rating with a Bayesian average, so one five-star review does not rank a newcomer first', function (): void {
    $newcomer = craftsman(['rating_sum' => 5, 'rating_count' => 1]);
    $established = craftsman(['rating_sum' => 192, 'rating_count' => 40]);
    $unrated = craftsman();
    $poor = craftsman(['rating_sum' => 20, 'rating_count' => 10]);

    expect(listedCraftsmen())->toBe([$established->id, $newcomer->id, $unrated->id, $poor->id])
        ->and(listedCraftsmen('sort=rating'))->toBe([$established->id, $newcomer->id, $unrated->id, $poor->id]);
});

it('breaks a tie of ratings by the newest', function (): void {
    $first = craftsman();
    $second = craftsman();
    $third = craftsman(['rating_sum' => 4, 'rating_count' => 1]);

    // Four stars in one review is the prior's own average: all three tie.
    expect(listedCraftsmen())->toBe([$third->id, $second->id, $first->id]);
});

it('orders by jobs done and by the newest', function (): void {
    $few = craftsman(['jobs_done' => 3]);
    $many = craftsman(['jobs_done' => 80]);
    $none = craftsman();
    $alsoMany = craftsman(['jobs_done' => 80]);

    expect(listedCraftsmen('sort=jobs_done'))->toBe([$alsoMany->id, $many->id, $few->id, $none->id])
        ->and(listedCraftsmen('sort=newest'))->toBe([$alsoMany->id, $none->id, $many->id, $few->id]);
});

it('orders by the nearest, by PostGIS, paged by cursor', function (): void {
    $far = craftsman(['location' => new Point(30.4105, 30.5085), 'service_radius_m' => 30_000]);
    $near = craftsman(['location' => new Point(30.3715, 30.5085), 'service_radius_m' => 30_000]);
    $middle = craftsman(['location' => new Point(30.3905, 30.5085), 'service_radius_m' => 30_000]);

    foreach (range(1, 20) as $index) {
        craftsman(['location' => new Point(30.3705 + 0.05 + $index / 1000, 30.5085), 'service_radius_m' => 30_000]);
    }

    $first = $this->getJson('/api/v1/providers?sort=nearest&lat=30.3705&lng=30.5085')->assertOk();
    $second = $this->getJson('/api/v1/providers?sort=nearest&lat=30.3705&lng=30.5085&cursor='.$first->json('meta.next_cursor'))->assertOk();

    expect(array_slice($first->json('data.*.id'), 0, 3))->toBe([$near->id, $middle->id, $far->id])
        ->and($first->json('data'))->toHaveCount(20)
        ->and($second->json('data'))->toHaveCount(3)
        ->and(array_intersect($first->json('data.*.id'), $second->json('data.*.id')))->toBe([]);
});

it('refuses filters that make no sense', function (string $query, string $field): void {
    $this->getJson("/api/v1/providers?{$query}")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors([$field]);
})->with([
    'nearest without a location' => ['sort=nearest', 'lat'],
    'half a location' => ['lat=30.37', 'lng'],
    'a latitude off the globe' => ['lat=95&lng=30', 'lat'],
    'an unknown sort' => ['sort=cheapest', 'sort'],
    'a trade that is not an id' => ['trade_id[]=plumber', 'trade_id.0'],
    'trades not as a list' => ['trade_id=plumber', 'trade_id'],
    'a district that is not an id' => ['district_id=second', 'district_id'],
    'verified as a word' => ['verified=yes', 'verified'],
]);

it('reads the rating order from the expression index, which holds the constants of the config', function (): void {
    craftsman();
    $rating = app(ProviderRating::class);

    $definition = DB::selectOne("select indexdef from pg_indexes where indexname = 'providers_published_rating_index'")?->indexdef;

    expect($rating->scoreBindings())->toBe([config('awez.services.rating.prior_stars'), config('awez.services.rating.prior_count')])
        ->and($definition)->toContain('(rating_sum + '.config('awez.services.rating.prior_stars').')')
        ->and($definition)->toContain('(rating_count + '.config('awez.services.rating.prior_count').')')
        ->and($definition)->toContain("WHERE ((status)::text = 'published'::text)");

    // A handful of rows is read faster in sequence: with that plan off, the order must come from the index.
    DB::statement('set local enable_seqscan = off');
    DB::statement('set local enable_sort = off');

    $plan = collect(Provider::query()
        ->fromSub(Provider::query()->published()->select('providers.*')->selectRaw(ProviderRating::SCORE_SQL.' as rating_score', $rating->scoreBindings()), 'providers')
        ->orderByDesc('rating_score')
        ->orderByDesc('id')
        ->limit(21)
        ->explain())->pluck('QUERY PLAN')->implode("\n");

    expect($plan)->toContain('Index Scan Backward using providers_published_rating_index');
});

it('gives the options of the craftsmen\'s screens: active trades, units, districts and limits', function (): void {
    Trade::factory()->create(['is_active' => false, 'slug' => 'retired']);
    $painter = Trade::factory()->create(['name_ar' => 'نقاش', 'name_en' => 'Painter', 'slug' => 'painter', 'icon' => 'paint-roller', 'sort_order' => 0]);

    $response = $this->getJson('/api/v1/services/options')->assertOk();

    $response->assertJsonPath('data.trades', [
        ['id' => $painter->id, 'slug' => 'painter', 'name_ar' => 'نقاش', 'name_en' => 'Painter', 'icon' => 'paint-roller'],
        ['id' => $this->plumber->id, 'slug' => 'plumber', 'name_ar' => 'سباك', 'name_en' => 'Plumber', 'icon' => 'wrench'],
    ])
        ->assertJsonPath('data.units', [
            ['value' => 'visit', 'label_ar' => 'الزيارة', 'label_en' => 'per visit'],
            ['value' => 'hour', 'label_ar' => 'الساعة', 'label_en' => 'per hour'],
            ['value' => 'job', 'label_ar' => 'المقطوعية', 'label_en' => 'per job'],
            ['value' => 'square_meter', 'label_ar' => 'المتر المربع', 'label_en' => 'per square metre'],
        ])
        ->assertJsonPath('data.districts.0.id', $this->district->id)
        ->assertJsonPath('data.districts.0.name_ar', 'الحي الثاني')
        ->assertJsonPath('data.limits', ['trades' => 5, 'service_radius_km' => ['min' => 1, 'max' => 30]]);
});

it('caches the options until a trade or a district changes', function (): void {
    $this->getJson('/api/v1/services/options')->assertJsonCount(1, 'data.trades');

    expect(Cache::has(ShowServicesOptions::CACHE_KEY))->toBeTrue();

    // Written behind the model's back: the cached answer stays.
    DB::table('trades')->where('id', $this->plumber->id)->update(['name_ar' => 'سبّاك']);
    $this->getJson('/api/v1/services/options')->assertJsonPath('data.trades.0.name_ar', 'سباك');

    Trade::factory()->create();
    $this->getJson('/api/v1/services/options')->assertJsonCount(2, 'data.trades')->assertJsonPath('data.trades.0.name_ar', 'سبّاك');

    District::factory()->for($this->city)->create();
    $this->getJson('/api/v1/services/options')->assertJsonCount(2, 'data.districts');

    $this->district->delete();
    $this->getJson('/api/v1/services/options')->assertJsonCount(1, 'data.districts');
});

it('gives a signed-in resident the craftsman\'s number and a WhatsApp link, logging nothing', function (): void {
    $owner = User::factory()->withPhone('01012345678')->create();
    $provider = craftsman(['user_id' => $owner->id]);
    Sanctum::actingAs(User::factory()->withPhone()->create());

    $this->postJson("/api/v1/providers/{$provider->id}/contact")
        ->assertOk()
        ->assertExactJson(['data' => ['phone' => '+201012345678', 'whatsapp_url' => 'https://wa.me/201012345678']]);

    expect(Activity::query()->count())->toBe(0);
});

it('gives no number for a craftsman who is not published, has none, or to a guest', function (): void {
    $hidden = Provider::factory()->for(User::factory()->withPhone())->paused()->create();
    $noPhone = craftsman(['user_id' => User::factory()->create()->id]);
    $published = craftsman(['user_id' => User::factory()->withPhone()->create()->id]);

    $this->postJson("/api/v1/providers/{$published->id}/contact")->assertUnauthorized();

    Sanctum::actingAs(User::factory()->withPhone()->create());

    $this->postJson("/api/v1/providers/{$hidden->id}/contact")->assertNotFound();
    $this->postJson("/api/v1/providers/{$noPhone->id}/contact")->assertConflict()->assertJsonPath('code', 'contact_unavailable');
});

it('counts the numbers a resident asks for across every kind of content: 30 an hour together', function (): void {
    $provider = craftsman(['user_id' => User::factory()->withPhone()->create()->id]);
    $property = Property::factory()->for(User::factory()->withPhone())->published()->create();
    Sanctum::actingAs(User::factory()->withPhone()->create());

    foreach (range(1, 15) as $ignored) {
        $this->postJson("/api/v1/providers/{$provider->id}/contact")->assertOk();
        $this->postJson("/api/v1/properties/{$property->id}/contact")->assertOk();
    }

    $this->postJson("/api/v1/providers/{$provider->id}/contact")->assertTooManyRequests()->assertJsonPath('code', 'too_many_requests');
    $this->postJson("/api/v1/properties/{$property->id}/contact")->assertTooManyRequests();
});

it('never carries the account\'s number, id or email in the list, the page or the options', function (): void {
    $owner = User::factory()->withPhone('01098765432')->create(['email' => 'craftsman.owner@example.com']);
    $provider = craftsman(['user_id' => $owner->id]);
    $traces = ['+201098765432', '201098765432', '01098765432', '1098765432', 'craftsman.owner@example.com'];

    $responses = [
        $this->getJson('/api/v1/providers')->assertOk(),
        $this->getJson("/api/v1/providers/{$provider->id}")->assertOk(),
        $this->getJson('/api/v1/services/options')->assertOk(),
    ];

    foreach ($responses as $response) {
        foreach ($traces as $trace) {
            expect(str_contains((string) $response->getContent(), $trace))->toBeFalse("a public answer carries {$trace}");
        }
    }
});
