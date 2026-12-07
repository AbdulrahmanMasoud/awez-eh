<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Actions\ListUsedItems;
use App\Domains\Marketplace\Actions\ShowMarketplaceOptions;
use App\Domains\Marketplace\Actions\UpdateMarketplaceSettings;
use App\Domains\Marketplace\Data\UsedItemFilters;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Enums\UsedItemSort;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\RealEstate\Models\Property;
use App\Support\Geo\Point;
use Brick\Money\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create(['name_ar' => 'الحي الثاني', 'name_en' => 'Second District']);
});

/**
 * A published used item in the test city.
 *
 * @param  array<string, mixed>  $attributes
 */
function listedItem(array $attributes = []): UsedItem
{
    return UsedItem::factory()->published()
        ->recycle(test()->city)
        ->recycle(test()->district)
        ->create([
            'category' => UsedItemCategory::Furniture,
            'condition' => ItemCondition::Good,
            'price' => Money::of(1000, 'EGP'),
            'negotiable' => false,
            'location' => new Point(30.3705, 30.5085),
            ...$attributes,
        ]);
}

/**
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function listedItemIds(array $query = []): array
{
    return test()->getJson('/api/v1/used-items?'.http_build_query($query))->assertOk()->json('data.*.id');
}

it('lists published items only, newest first', function (): void {
    $older = listedItem();
    $newer = listedItem();

    foreach ([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected, ContentStatus::Sold, ContentStatus::Archived] as $status) {
        UsedItem::factory()->inStatus($status)->create();
    }

    expect(listedItemIds())->toBe([$newer->id, $older->id]);
});

it('pages by cursor, 20 at a time', function (): void {
    UsedItem::factory()->published()->recycle($this->city)->recycle($this->district)->count(23)->create();

    $first = $this->getJson('/api/v1/used-items')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.per_page', 20);
    $second = $this->getJson('/api/v1/used-items?cursor='.$first->json('meta.next_cursor'))->assertOk()->assertJsonCount(3, 'data');

    expect($second->json('meta.next_cursor'))->toBeNull()
        ->and(array_intersect($first->json('data.*.id'), $second->json('data.*.id')))->toBe([]);
});

it('filters by each field', function (): void {
    $elsewhere = District::factory()->for($this->city)->create();
    $chair = listedItem();
    $phone = listedItem(['category' => UsedItemCategory::Mobiles, 'condition' => ItemCondition::LikeNew, 'price' => Money::of(9000, 'EGP'), 'negotiable' => true]);
    $books = listedItem(['category' => UsedItemCategory::Books, 'condition' => ItemCondition::Fair, 'price' => Money::of(150, 'EGP'), 'district_id' => $elsewhere->id]);

    expect(listedItemIds(['category' => ['mobiles']]))->toBe([$phone->id])
        ->and(listedItemIds(['category' => ['books', 'furniture']]))->toBe([$books->id, $chair->id])
        ->and(listedItemIds(['condition' => 'like_new']))->toBe([$phone->id])
        ->and(listedItemIds(['price_min' => '1000']))->toBe([$phone->id, $chair->id])
        ->and(listedItemIds(['price_max' => '1000']))->toBe([$books->id, $chair->id])
        ->and(listedItemIds(['price_min' => '151', 'price_max' => '8999.99']))->toBe([$chair->id])
        ->and(listedItemIds(['negotiable' => 'true']))->toBe([$phone->id])
        ->and(listedItemIds(['negotiable' => 'false']))->toBe([$books->id, $chair->id])
        ->and(listedItemIds(['negotiable' => '0']))->toBe([$books->id, $chair->id])
        ->and(listedItemIds(['district_id' => $elsewhere->id]))->toBe([$books->id])
        ->and(listedItemIds(['category' => ['books'], 'condition' => 'good']))->toBe([]);
});

it('reads prices in pounds without a float, to the piaster', function (): void {
    $item = listedItem(['price' => Money::of('1999.99', 'EGP')]);

    expect(listedItemIds(['price_max' => '1999.98']))->toBe([])
        ->and(listedItemIds(['price_max' => '1999.99']))->toBe([$item->id])
        ->and(listedItemIds(['price_min' => '1999.99']))->toBe([$item->id])
        ->and(listedItemIds(['price_min' => '2000']))->toBe([]);

    $this->getJson("/api/v1/used-items/{$item->id}")->assertJsonPath('data.price', ['amount' => '1999.99', 'currency' => 'EGP']);
});

it('sorts by price both ways and by distance, always ending on the id', function (): void {
    $cheap = listedItem(['price' => Money::of(100, 'EGP'), 'location' => new Point(30.3900, 30.5085)]);
    $dearFar = listedItem(['price' => Money::of(900, 'EGP'), 'location' => new Point(30.4000, 30.5085)]);
    $dearNear = listedItem(['price' => Money::of(900, 'EGP'), 'location' => new Point(30.3710, 30.5085)]);

    expect(listedItemIds(['sort' => 'price_asc']))->toBe([$cheap->id, $dearFar->id, $dearNear->id])
        ->and(listedItemIds(['sort' => 'price_desc']))->toBe([$dearNear->id, $dearFar->id, $cheap->id])
        ->and(listedItemIds(['sort' => 'newest']))->toBe([$dearNear->id, $dearFar->id, $cheap->id])
        ->and(listedItemIds(['sort' => 'nearest', 'lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 20000]))->toBe([$dearNear->id, $cheap->id, $dearFar->id]);

    $this->getJson('/api/v1/used-items?sort=nearest&lat=30.3705&lng=30.5085&radius_m=20000')
        ->assertJsonPath('data.0.distance_m', 55);
    expect($this->getJson('/api/v1/used-items')->json('data.0'))->not->toHaveKey('distance_m');
});

it('pages each sort by cursor without repeating or losing an item', function (string $sort): void {
    foreach (range(1, 23) as $index) {
        listedItem(['price' => Money::of(100 * ($index % 4 + 1), 'EGP'), 'location' => new Point(30.3705 + ($index % 5) / 1000, 30.5085)]);
    }

    $query = ['sort' => $sort, 'lat' => 30.3705, 'lng' => 30.5085];
    $first = $this->getJson('/api/v1/used-items?'.http_build_query($query))->assertOk()->assertJsonCount(20, 'data');
    $second = $this->getJson('/api/v1/used-items?'.http_build_query([...$query, 'cursor' => $first->json('meta.next_cursor')]))->assertOk()->assertJsonCount(3, 'data');

    expect(array_unique([...$first->json('data.*.id'), ...$second->json('data.*.id')]))->toHaveCount(23);
})->with(['newest', 'price_asc', 'price_desc', 'nearest']);

it('keeps only what is within the radius, 5 km by default, and never an item without a pin', function (): void {
    $near = listedItem(['location' => new Point(30.3750, 30.5085)]);
    $sixKilometres = listedItem(['location' => new Point(30.4250, 30.5085)]);
    $noPin = listedItem(['location' => null]);

    expect(listedItemIds(['lat' => 30.3705, 'lng' => 30.5085]))->toBe([$near->id])
        ->and(listedItemIds(['lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 7000]))->toBe([$sixKilometres->id, $near->id])
        ->and(listedItemIds(['sort' => 'nearest', 'lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 20000]))->toBe([$near->id, $sixKilometres->id])
        ->and(listedItemIds())->toBe([$noPin->id, $sixKilometres->id, $near->id]);
});

it('refuses filters it cannot read', function (array $query, string $field): void {
    $this->getJson('/api/v1/used-items?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors($field);
})->with([
    'an unknown category' => [['category' => ['weapons']], 'category.0'],
    'a category that is not a list' => [['category' => 'furniture'], 'category'],
    'an unknown condition' => [['condition' => 'broken'], 'condition'],
    'a price that is not one' => [['price_min' => 'cheap'], 'price_min'],
    'a highest price under the lowest' => [['price_min' => '500', 'price_max' => '100'], 'price_max'],
    'negotiable as a word' => [['negotiable' => 'yes'], 'negotiable'],
    'a district that is not an id' => [['district_id' => 'second'], 'district_id'],
    'a latitude without a longitude' => [['lat' => 30.37], 'lng'],
    'nearest without a point' => [['sort' => 'nearest'], 'lat'],
    'a radius beyond 20 km' => [['lat' => 30.37, 'lng' => 30.5, 'radius_m' => 20001], 'radius_m'],
    'an unknown sort' => [['sort' => 'rented'], 'sort'],
]);

it('reads each sort and the category filter from a partial index on published rows', function (): void {
    listedItem();
    $indexes = collect(DB::select("select indexname, indexdef from pg_indexes where tablename = 'used_items' and indexname like 'used_items_published_%'"))
        ->pluck('indexdef', 'indexname');

    expect($indexes->keys()->sort()->values()->all())->toBe([
        'used_items_published_category_index', 'used_items_published_condition_index', 'used_items_published_negotiable_index',
        'used_items_published_newest_index', 'used_items_published_price_index',
    ]);
    foreach ($indexes as $definition) {
        expect($definition)->toContain("WHERE ((status)::text = 'published'::text)");
    }

    // A handful of rows is read faster in sequence: with that plan off, the order must come from the index.
    DB::statement('set local enable_seqscan = off');
    DB::statement('set local enable_sort = off');
    DB::statement('set local enable_bitmapscan = off');

    // The plan of the query the list really runs, taken from the query log.
    $plan = function (UsedItemFilters $filters): string {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(ListUsedItems::class)->handle($filters);
        DB::disableQueryLog();
        $query = collect(DB::getQueryLog())->first(fn (array $entry): bool => str_contains($entry['query'], 'limit 21'));

        return collect(DB::select('explain '.$query['query'], $query['bindings']))->pluck('QUERY PLAN')->implode("\n");
    };

    expect($plan(new UsedItemFilters))->toContain('Index Scan Backward using used_items_published_newest_index')
        ->and($plan(new UsedItemFilters(sort: UsedItemSort::PriceAsc)))->toContain('Index Scan using used_items_published_price_index')
        ->and($plan(new UsedItemFilters(sort: UsedItemSort::PriceDesc)))->toContain('Index Scan Backward using used_items_published_price_index')
        ->and($plan(new UsedItemFilters(categories: [UsedItemCategory::Furniture])))->toContain('Index Scan Backward using used_items_published_category_index')
        ->and($plan(new UsedItemFilters(condition: ItemCondition::Good)))->toContain('Index Scan Backward using used_items_published_condition_index');
});

it('shows the pin rounded to about 100 m, exact to its seller only, and null without one', function (): void {
    $seller = User::factory()->withPhone()->create();
    $item = listedItem(['user_id' => $seller->id, 'location' => new Point(30.370512, 30.508531)]);
    $noPin = listedItem(['location' => null]);

    $this->getJson("/api/v1/used-items/{$item->id}")->assertJsonPath('data.location', ['lat' => 30.371, 'lng' => 30.509, 'exact' => false]);
    $this->getJson('/api/v1/used-items')->assertJsonPath('data.1.location', ['lat' => 30.371, 'lng' => 30.509, 'exact' => false]);
    $this->getJson("/api/v1/used-items/{$noPin->id}")->assertJsonPath('data.location', null);

    Sanctum::actingAs(User::factory()->withPhone()->create());
    $this->getJson("/api/v1/used-items/{$item->id}")->assertJsonPath('data.location.exact', false);

    Sanctum::actingAs($seller);
    $this->getJson("/api/v1/used-items/{$item->id}")->assertJsonPath('data.location', ['lat' => 30.370512, 'lng' => 30.508531, 'exact' => true]);
});

it('shows an item with what a buyer needs and the seller, never their number', function (): void {
    $seller = User::factory()->withPhone('01012345678')->create(['name' => 'منى إبراهيم', 'created_at' => '2026-11-20 10:00:00']);
    $item = listedItem([
        'user_id' => $seller->id,
        'title' => 'كنبة 3 مقاعد',
        'description' => 'كنبة مودرن بحالة كويسة.',
        'negotiable' => true,
        'views_count' => 0,
        'published_at' => '2026-12-06 09:00:00',
    ]);

    $this->getJson("/api/v1/used-items/{$item->id}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $item->id,
            'is_favorite' => false,
            'category' => 'furniture',
            'title' => 'كنبة 3 مقاعد',
            'description' => 'كنبة مودرن بحالة كويسة.',
            'price' => ['amount' => '1000.00', 'currency' => 'EGP'],
            'negotiable' => true,
            'condition' => 'good',
            'district' => ['id' => $this->district->id, 'name' => 'الحي الثاني'],
            'location' => ['lat' => 30.371, 'lng' => 30.509, 'exact' => false],
            'views_count' => 1,
            'published_at' => '2026-12-06T09:00:00Z',
            'photos' => [],
            'seller' => ['id' => $seller->id, 'name' => 'منى إبراهيم', 'avatar_url' => null, 'member_since' => '2026-11-20', 'has_confirmed_phone' => true],
        ]]);
});

it('answers 404 for what is not published, unless it is the seller\'s own', function (ContentStatus $status): void {
    $seller = User::factory()->create();
    $item = UsedItem::factory()->for($seller)->inStatus($status)->create();

    $this->getJson("/api/v1/used-items/{$item->id}")->assertNotFound()->assertJsonPath('code', 'not_found');

    Sanctum::actingAs(User::factory()->withPhone()->create());
    $this->getJson("/api/v1/used-items/{$item->id}")->assertNotFound();

    Sanctum::actingAs($seller);
    $this->getJson("/api/v1/used-items/{$item->id}")->assertOk()->assertJsonPath('data.id', $item->id);
})->with([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected, ContentStatus::Sold, ContentStatus::Archived]);

it('answers 404 for an id that is not one', function (): void {
    $this->getJson('/api/v1/used-items/not-an-id')->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->getJson('/api/v1/used-items/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d')->assertNotFound();
});

it('counts a view once a day per account or address, never the seller\'s, without touching the row\'s date', function (): void {
    Date::setTestNow('2026-12-06 10:00:00');
    $seller = User::factory()->create();
    $item = listedItem(['user_id' => $seller->id, 'views_count' => 0, 'updated_at' => '2026-12-01 08:00:00']);
    $views = fn (): int => (int) DB::table('used_items')->where('id', $item->id)->value('views_count');

    $this->getJson("/api/v1/used-items/{$item->id}")->assertJsonPath('data.views_count', 1);
    $this->getJson("/api/v1/used-items/{$item->id}")->assertJsonPath('data.views_count', 1);
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->getJson("/api/v1/used-items/{$item->id}")->assertJsonPath('data.views_count', 2);

    Sanctum::actingAs($seller);
    $this->getJson("/api/v1/used-items/{$item->id}");
    expect($views())->toBe(2);

    Sanctum::actingAs(User::factory()->withPhone()->create());
    $this->getJson("/api/v1/used-items/{$item->id}");
    $this->getJson("/api/v1/used-items/{$item->id}");
    expect($views())->toBe(3);

    Date::setTestNow('2026-12-07 00:00:01');
    $this->getJson("/api/v1/used-items/{$item->id}");

    expect($views())->toBe(4)
        ->and(DB::table('used_items')->where('id', $item->id)->value('updated_at'))->toBe('2026-12-01 08:00:00');
});

it('counts an item\'s views apart from a property\'s', function (): void {
    $item = listedItem(['views_count' => 0]);
    $property = Property::factory()->published()->create(['views_count' => 0]);

    $this->getJson("/api/v1/properties/{$property->id}")->assertJsonPath('data.views_count', 1);
    $this->getJson("/api/v1/used-items/{$item->id}")->assertJsonPath('data.views_count', 1);
});

it('gives the options: categories and conditions with labels and icons, districts, what may not be sold', function (): void {
    $response = $this->getJson('/api/v1/marketplace/options')->assertOk();

    $response->assertJsonCount(9, 'data.categories')
        ->assertJsonPath('data.categories.0', ['value' => 'furniture', 'label_ar' => 'أثاث', 'label_en' => 'Furniture', 'icon' => 'sofa'])
        ->assertJsonPath('data.categories.8', ['value' => 'other', 'label_ar' => 'حاجات تانية', 'label_en' => 'Other', 'icon' => 'package'])
        ->assertJsonPath('data.conditions', [
            ['value' => 'new', 'label_ar' => 'جديد', 'label_en' => 'New', 'icon' => 'sparkles'],
            ['value' => 'like_new', 'label_ar' => 'زي الجديد', 'label_en' => 'Like new', 'icon' => 'badge-check'],
            ['value' => 'good', 'label_ar' => 'حالة كويسة', 'label_en' => 'Good', 'icon' => 'thumbs-up'],
            ['value' => 'fair', 'label_ar' => 'مستعمل وفيه عيوب', 'label_en' => 'Used, with flaws', 'icon' => 'wrench'],
        ])
        ->assertJsonPath('data.districts', [['id' => $this->district->id, 'city_id' => $this->city->id, 'name_ar' => 'الحي الثاني', 'name_en' => 'Second District']])
        ->assertJsonPath('data.prohibited_items', [
            ['name_ar' => 'أسلحة', 'name_en' => 'Weapons'],
            ['name_ar' => 'أدوية', 'name_en' => 'Medicines'],
            ['name_ar' => 'حيوانات', 'name_en' => 'Animals'],
            ['name_ar' => 'بضاعة مقلدة', 'name_en' => 'Counterfeit goods'],
        ]);

    expect(collect($response->json('data.categories'))->pluck('icon')->unique())->toHaveCount(9)
        ->and($this->withHeader('Accept-Language', 'en')->getJson('/api/v1/marketplace/options')->json('data'))->toBe($response->json('data'));
});

it('caches the options until a district or the marketplace\'s settings change', function (): void {
    $this->getJson('/api/v1/marketplace/options')->assertJsonCount(1, 'data.districts');

    expect(Cache::has(ShowMarketplaceOptions::CACHE_KEY))->toBeTrue();

    // Written behind the model's back: the cached answer stays.
    DB::table('districts')->where('id', $this->district->id)->update(['name_ar' => 'الحي التاني']);
    $this->getJson('/api/v1/marketplace/options')->assertJsonPath('data.districts.0.name_ar', 'الحي الثاني');

    District::factory()->for($this->city)->create();
    $this->getJson('/api/v1/marketplace/options')->assertJsonCount(2, 'data.districts');

    app(UpdateMarketplaceSettings::class)->handle(User::factory()->admin()->create(), ['prohibited_items' => [['name_ar' => 'سجاير', 'name_en' => 'Cigarettes']]]);
    $this->getJson('/api/v1/marketplace/options')->assertJsonPath('data.prohibited_items', [['name_ar' => 'سجاير', 'name_en' => 'Cigarettes']]);
});

it('gives a signed-in resident the seller\'s number and a WhatsApp link, logging nothing', function (): void {
    $item = listedItem(['user_id' => User::factory()->withPhone('01012345678')->create()->id]);
    Sanctum::actingAs(User::factory()->withPhone()->create());

    $this->postJson("/api/v1/used-items/{$item->id}/contact")
        ->assertOk()
        ->assertExactJson(['data' => ['phone' => '+201012345678', 'whatsapp_url' => 'https://wa.me/201012345678']]);

    expect(Activity::query()->count())->toBe(0);
});

it('gives no number for an item that is not published, whose seller has none, or to a guest', function (ContentStatus $status): void {
    $hidden = UsedItem::factory()->for(User::factory()->withPhone())->inStatus($status)->create();
    $noPhone = listedItem(['user_id' => User::factory()->create()->id]);
    $published = listedItem(['user_id' => User::factory()->withPhone()->create()->id]);

    $this->postJson("/api/v1/used-items/{$published->id}/contact")->assertUnauthorized();

    Sanctum::actingAs(User::factory()->withPhone()->create());

    $this->postJson("/api/v1/used-items/{$hidden->id}/contact")->assertNotFound();
    $this->postJson("/api/v1/used-items/{$noPhone->id}/contact")->assertConflict()->assertJsonPath('code', 'contact_unavailable');
})->with([ContentStatus::Sold, ContentStatus::Paused, ContentStatus::PendingReview, ContentStatus::Archived]);

it('counts the numbers a resident asks for with every other kind: 30 an hour together', function (): void {
    $item = listedItem(['user_id' => User::factory()->withPhone()->create()->id]);
    $property = Property::factory()->for(User::factory()->withPhone())->published()->create();
    Sanctum::actingAs(User::factory()->withPhone()->create());

    foreach (range(1, 15) as $ignored) {
        $this->postJson("/api/v1/used-items/{$item->id}/contact")->assertOk();
        $this->postJson("/api/v1/properties/{$property->id}/contact")->assertOk();
    }

    $this->postJson("/api/v1/used-items/{$item->id}/contact")->assertTooManyRequests()->assertJsonPath('code', 'too_many_requests');
    $this->postJson("/api/v1/properties/{$property->id}/contact")->assertTooManyRequests();
});

it('never carries the seller\'s number, account id or email in the list, the page or the options', function (): void {
    $seller = User::factory()->withPhone('01098765432')->create(['email' => 'item.seller@example.com']);
    $item = listedItem(['user_id' => $seller->id]);
    $traces = ['+201098765432', '201098765432', '01098765432', '1098765432', 'item.seller@example.com'];

    $responses = [
        'the list' => $this->getJson('/api/v1/used-items')->assertOk()->assertJsonPath('data.0.id', $item->id),
        'the list by price' => $this->getJson('/api/v1/used-items?sort=price_asc&category[]=furniture&negotiable=false')->assertOk()->assertJsonPath('data.0.id', $item->id),
        'the list by distance' => $this->getJson('/api/v1/used-items?sort=nearest&lat=30.3705&lng=30.5085')->assertOk()->assertJsonPath('data.0.id', $item->id),
        'the page' => $this->getJson("/api/v1/used-items/{$item->id}")->assertOk(),
        'the options' => $this->getJson('/api/v1/marketplace/options')->assertOk(),
    ];

    // The same answers for a signed-in resident who is not the seller.
    Sanctum::actingAs(User::factory()->withPhone()->create());
    $responses['the list, signed in'] = $this->getJson('/api/v1/used-items')->assertOk()->assertJsonPath('data.0.id', $item->id);
    $responses['the page, signed in'] = $this->getJson("/api/v1/used-items/{$item->id}")->assertOk();

    foreach ($responses as $name => $response) {
        foreach ($traces as $trace) {
            expect(str_contains((string) $response->getContent(), $trace))->toBeFalse("{$name} carries {$trace}");
        }
    }
});
