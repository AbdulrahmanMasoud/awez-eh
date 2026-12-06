<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Marketplace\Enums\ItemCondition;
use App\Domains\Marketplace\Enums\UsedItemCategory;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\OpeningHour;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Enums\PropertyType;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Search\Models\SearchedTerm;
use App\Domains\Services\Enums\ProviderVerification;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Support\Geo\Point;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\CollectionEngine;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create(['name_ar' => 'الحي الثاني']);
    $this->elsewhere = District::factory()->for($this->city)->create(['name_ar' => 'الحي الخامس']);
    $this->centre = new Point(30.3705, 30.5085);
    // About 3.3 km north of the centre.
    $this->far = new Point(30.4000, 30.5085);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function qProperty(string $title, array $attributes = []): Property
{
    return Property::factory()->published()->recycle(test()->city)->recycle(test()->district)->create([
        'title' => $title,
        'description' => 'وصف',
        'purpose' => PropertyPurpose::Sale,
        'rent_period' => null,
        'type' => PropertyType::Apartment,
        'price' => Money::of(1_000_000, 'EGP'),
        'bedrooms' => 3,
        'location' => test()->centre,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function qCraftsman(string $name, Trade $trade, array $attributes = []): Provider
{
    return Provider::factory()->published()->recycle(test()->city)->recycle(test()->district)->withTrade($trade)
        ->create(['display_name' => $name, 'bio' => null, 'location' => test()->centre, 'service_radius_m' => 5_000, ...$attributes]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function qPlace(string $name, PlaceCategory $category, array $attributes = []): Place
{
    $place = Place::factory()->published()->unclaimed()->recycle(test()->city)->recycle(test()->district)->for($category, 'category')
        ->create(['name' => $name, 'description' => null, 'location' => test()->centre, 'delivers' => false, ...$attributes]);
    $place->syncSearchText();

    return $place;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function qItem(string $title, array $attributes = []): UsedItem
{
    return UsedItem::factory()->published()->recycle(test()->city)->recycle(test()->district)->create([
        'title' => $title,
        'description' => 'وصف',
        'category' => UsedItemCategory::Appliances,
        'condition' => ItemCondition::Good,
        'price' => Money::of(1000, 'EGP'),
        'negotiable' => false,
        'location' => test()->centre,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function searchedIds(string $list, array $query): array
{
    return test()->getJson("/api/v1/{$list}?".http_build_query($query))->assertOk()->json('data.*.id');
}

// ---------------------------------------------------------------- properties

it('searches properties with every filter and sort', function (): void {
    $rent = qProperty('شقة للإيجار 3 غرف', ['purpose' => PropertyPurpose::Rent, 'rent_period' => 'monthly', 'price' => Money::of(6000, 'EGP')]);
    $cheap = qProperty('شقة للبيع بحري', ['price' => Money::of(800_000, 'EGP')]);
    $dear = qProperty('شقة للبيع دور أرضي', ['price' => Money::of(2_000_000, 'EGP'), 'bedrooms' => 4, 'district_id' => $this->elsewhere->id, 'location' => $this->far]);
    $villa = qProperty('فيلا للبيع بحديقة', ['type' => PropertyType::Villa]);
    Property::factory()->inStatus(ContentStatus::PendingReview)->create(['title' => 'شقة للبيع لم تراجع']);

    expect(searchedIds('properties', ['q' => 'شقة']))->toBe([$dear->id, $cheap->id, $rent->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'purpose' => 'sale']))->toBe([$dear->id, $cheap->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'district_id' => [$this->elsewhere->id]]))->toBe([$dear->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'price_max' => '900000']))->toBe([$cheap->id, $rent->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'bedrooms_min' => 4]))->toBe([$dear->id])
        ->and(searchedIds('properties', ['q' => 'للبيع', 'type' => ['villa']]))->toBe([$villa->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 1000]))->toBe([$cheap->id, $rent->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'sort' => 'price_asc']))->toBe([$rent->id, $cheap->id, $dear->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'sort' => 'price_desc']))->toBe([$dear->id, $cheap->id, $rent->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'sort' => 'newest']))->toBe([$dear->id, $cheap->id, $rent->id])
        ->and(searchedIds('properties', ['q' => 'بيع', 'sort' => 'nearest', 'lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 20000]))->toBe([$cheap->id, $villa->id, $dear->id])
        ->and(searchedIds('properties', ['q' => 'سباك']))->toBe([]);
});

it('orders by relevance when q comes without a sort, and says what it compared', function (): void {
    $both = qProperty('شقة للإيجار');
    $one = qProperty('شقة للبيع');
    $newest = qProperty('شقق للإيجار');

    $response = $this->getJson('/api/v1/properties?'.http_build_query(['q' => 'الشقّة']))->assertOk();

    // Exact words first, the newest of them first; the plural after.
    expect($response->json('data.*.id'))->toBe([$one->id, $both->id, $newest->id])
        ->and($response->json('meta.search'))->toBe(['term' => 'شقه', 'hint' => null])
        ->and(searchedIds('properties', ['q' => 'شقه', 'sort' => 'relevance']))->toBe([$one->id, $both->id, $newest->id])
        ->and($this->getJson('/api/v1/properties')->assertOk()->json('meta'))->not->toHaveKey('search');
});

it('pages a search by cursor without repeating or losing a row', function (string $sort): void {
    foreach (range(1, 45) as $number) {
        qProperty("شقة رقم {$number}", ['price' => Money::of(1000 * ($number % 7 + 1), 'EGP')]);
    }
    qProperty('محل تجاري');

    $seen = [];
    $cursor = null;
    $pages = 0;

    do {
        $response = $this->getJson('/api/v1/properties?'.http_build_query(array_filter(['q' => 'شقه', 'sort' => $sort, 'cursor' => $cursor])))->assertOk();
        $seen = [...$seen, ...$response->json('data.*.id')];
        $cursor = $response->json('meta.next_cursor');
        $pages++;
    } while ($cursor !== null && $pages < 10);

    expect($pages)->toBe(3)
        ->and($seen)->toHaveCount(45)
        ->and(array_unique($seen))->toHaveCount(45);
})->with(['relevance', 'price_asc', 'newest']);

it('answers an empty list with a hint when nothing of the term can be compared', function (string $list, string $q): void {
    qProperty('شقة في الحي');
    qItem('تي في سامسونج');

    $this->getJson("/api/v1/{$list}?".http_build_query(['q' => $q]))
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.search', ['term' => '', 'hint' => 'اكتب كلمة من ٣ حروف أو أكتر.'])
        ->assertJsonPath('meta.next_cursor', null);

    $this->getJson("/api/v1/{$list}?".http_build_query(['q' => $q]), ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('meta.search.hint', 'Type a word of 3 letters or more.');

    expect(SearchedTerm::query()->count())->toBe(0);
})->with([
    ['properties', 'في'],
    ['properties', 'من لا'],
    ['properties', '؟'],
    ['providers', 'في'],
    ['places', 'في'],
    ['used-items', 'تي'],
]);

it('lists everything, as before, when q is empty', function (): void {
    $property = qProperty('شقة');

    expect(searchedIds('properties', ['q' => '']))->toBe([$property->id])
        ->and(searchedIds('properties', ['q' => '   ']))->toBe([$property->id]);
});

it('refuses the sort relevance without q, and a q too long', function (string $list): void {
    $this->getJson("/api/v1/{$list}?sort=relevance")->assertUnprocessable()->assertJsonValidationErrors('q');
    $this->getJson("/api/v1/{$list}?".http_build_query(['q' => str_repeat('ش', 101)]))->assertUnprocessable()->assertJsonValidationErrors('q');
    $this->getJson("/api/v1/{$list}?".http_build_query(['q' => ['شقة']]))->assertUnprocessable()->assertJsonValidationErrors('q');
})->with(['properties', 'providers', 'places', 'used-items']);

it('finds past the first hits when a filter narrows a broad term', function (): void {
    config(['awez.search.max_hits' => 3]);

    $old = qProperty('شقة للبيع قديمة', ['district_id' => $this->elsewhere->id]);
    foreach (range(1, 5) as $number) {
        qProperty("شقة للبيع {$number}");
    }

    // The filter is part of the search: the one row of the district is found though five newer rows match as well.
    expect(searchedIds('properties', ['q' => 'شقه', 'district_id' => [$this->elsewhere->id]]))->toBe([$old->id])
        ->and(searchedIds('properties', ['q' => 'شقه']))->toHaveCount(3);
});

// ---------------------------------------------------------------- craftsmen

it('searches craftsmen by trade, name and bio with every filter and sort', function (): void {
    $plumbing = Trade::factory()->create(['name_ar' => 'سباك', 'name_en' => 'Plumber']);
    $electricity = Trade::factory()->create(['name_ar' => 'كهربائي', 'name_en' => 'Electrician']);
    $best = qCraftsman('الأسطى محمود', $plumbing, ['rating_sum' => 50, 'rating_count' => 10, 'jobs_done' => 3]);
    $verified = qCraftsman('الأسطى حسن', $plumbing, ['rating_sum' => 30, 'rating_count' => 10, 'jobs_done' => 40, 'verification' => ProviderVerification::Verified, 'verified_at' => now(), 'district_id' => $this->elsewhere->id]);
    $far = qCraftsman('الأسطى سيد', $plumbing, ['rating_sum' => 40, 'rating_count' => 10, 'location' => $this->far, 'service_radius_m' => 1_000]);
    $electrician = qCraftsman('الأسطى علاء', $electricity, ['bio' => 'كهرباء، وكمان سباكة خفيفة']);
    Provider::factory()->inStatus(ContentStatus::Paused)->withTrade($plumbing)->create();

    // Equal matches come the best rated first, as the list's own default order.
    expect(searchedIds('providers', ['q' => 'سباك']))->toBe([$best->id, $far->id, $verified->id, $electrician->id])
        ->and(searchedIds('providers', ['q' => 'plumber']))->toBe([$best->id, $far->id, $verified->id])
        ->and(searchedIds('providers', ['q' => 'سباك', 'verified' => 'true']))->toBe([$verified->id])
        ->and(searchedIds('providers', ['q' => 'سباك', 'district_id' => $this->elsewhere->id]))->toBe([$verified->id])
        ->and(searchedIds('providers', ['q' => 'سباك', 'trade_id' => [$electricity->id]]))->toBe([$electrician->id])
        // Only those whose own radius reaches the point.
        ->and(searchedIds('providers', ['q' => 'سباك', 'lat' => 30.3705, 'lng' => 30.5085]))->toBe([$best->id, $verified->id, $electrician->id])
        ->and(searchedIds('providers', ['q' => 'سباك', 'sort' => 'jobs_done']))->toBe([$verified->id, $best->id, $electrician->id, $far->id])
        ->and(searchedIds('providers', ['q' => 'سباك', 'sort' => 'rating']))->toBe([$best->id, $electrician->id, $far->id, $verified->id])
        ->and(searchedIds('providers', ['q' => 'سباك', 'sort' => 'newest']))->toBe([$electrician->id, $far->id, $verified->id, $best->id])
        ->and(searchedIds('providers', ['q' => 'سباك', 'sort' => 'nearest', 'lat' => 30.3705, 'lng' => 30.5085]))->toBe([$best->id, $verified->id, $electrician->id])
        ->and(searchedIds('providers', ['q' => 'محمود']))->toBe([$best->id])
        ->and(searchedIds('providers', ['q' => 'نجار']))->toBe([]);
});

// ---------------------------------------------------------------- places

it('searches places by name, category and items with every filter and sort', function (): void {
    // Friday 2026-12-04, 13:00 in Cairo.
    $this->travelTo(CarbonImmutable::parse('2026-12-04 11:00:00', 'UTC'));
    $restaurants = PlaceCategory::factory()->create(['name_ar' => 'مطاعم', 'name_en' => 'Restaurants']);
    $pharmacies = PlaceCategory::factory()->create(['name_ar' => 'صيدليات', 'name_en' => 'Pharmacies']);
    $pizzeria = qPlace('بيتزا نابولي', $restaurants, ['delivers' => true]);
    $bakery = qPlace('فطاطري السلطان', $restaurants, ['district_id' => $this->elsewhere->id, 'location' => $this->far]);
    PlaceItem::factory()->for($bakery)->create(['name' => 'بيتزا سي فود']);
    $pharmacy = qPlace('صيدلية الشفاء', $pharmacies);
    OpeningHour::factory()->for($pizzeria)->create(['weekday' => 5, 'opens_at' => '10:00', 'closes_at' => '23:00']);
    OpeningHour::factory()->for($bakery)->create(['weekday' => 5, 'opens_at' => '18:00', 'closes_at' => '23:00']);
    $hidden = Place::factory()->inStatus(ContentStatus::Rejected)->for($restaurants, 'category')->create(['name' => 'بيتزا مرفوضة']);
    $hidden->syncSearchText();

    // The name matches as well as the item; the newest of the two first.
    expect(searchedIds('places', ['q' => 'بيتزا']))->toBe([$bakery->id, $pizzeria->id])
        ->and(searchedIds('places', ['q' => 'بيتزا', 'open_now' => 'true']))->toBe([$pizzeria->id])
        ->and(searchedIds('places', ['q' => 'بيتزا', 'delivers' => 'true']))->toBe([$pizzeria->id])
        ->and(searchedIds('places', ['q' => 'بيتزا', 'district_id' => $this->elsewhere->id]))->toBe([$bakery->id])
        ->and(searchedIds('places', ['q' => 'بيتزا', 'category_id' => $pharmacies->id]))->toBe([])
        ->and(searchedIds('places', ['q' => 'بيتزا', 'lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 1000]))->toBe([$pizzeria->id])
        ->and(searchedIds('places', ['q' => 'بيتزا', 'sort' => 'name']))->toBe([$pizzeria->id, $bakery->id])
        ->and(searchedIds('places', ['q' => 'بيتزا', 'sort' => 'newest']))->toBe([$bakery->id, $pizzeria->id])
        ->and(searchedIds('places', ['q' => 'بيتزا', 'sort' => 'nearest', 'lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 20000]))->toBe([$pizzeria->id, $bakery->id])
        // The category's name, in the singular and in English.
        ->and(searchedIds('places', ['q' => 'مطعم']))->toBe([$bakery->id, $pizzeria->id])
        ->and(searchedIds('places', ['q' => 'pharmacy']))->toBe([$pharmacy->id])
        ->and(searchedIds('places', ['q' => 'صيدليه']))->toBe([$pharmacy->id]);
});

// ---------------------------------------------------------------- used items

it('searches used items with every filter and sort', function (): void {
    $fridge = qItem('تلاجة شارب 14 قدم', ['price' => Money::of(9000, 'EGP'), 'negotiable' => true]);
    $small = qItem('ثلاجة صغيرة للمكتب', ['price' => Money::of(2500, 'EGP'), 'condition' => ItemCondition::LikeNew, 'district_id' => $this->elsewhere->id, 'location' => $this->far]);
    $noPin = qItem('ثلاجة عرض للمحلات', ['price' => Money::of(15000, 'EGP'), 'category' => UsedItemCategory::Other, 'location' => null]);
    qItem('غسالة توشيبا');
    UsedItem::factory()->inStatus(ContentStatus::Sold)->create(['title' => 'ثلاجة اتباعت']);

    // تلاجة, as Egyptians write it, is found by ثلاجه and the other way round.
    expect(searchedIds('used-items', ['q' => 'ثلاجه']))->toBe([$noPin->id, $small->id, $fridge->id])
        ->and(searchedIds('used-items', ['q' => 'تلاجه']))->toBe([$fridge->id, $noPin->id, $small->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجه', 'category' => ['appliances']]))->toBe([$small->id, $fridge->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجه', 'condition' => 'like_new']))->toBe([$small->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجه', 'negotiable' => 'true']))->toBe([$fridge->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجه', 'price_min' => '3000', 'price_max' => '10000']))->toBe([$fridge->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجه', 'district_id' => $this->elsewhere->id]))->toBe([$small->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجه', 'lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 1000]))->toBe([$fridge->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجه', 'sort' => 'price_asc']))->toBe([$small->id, $fridge->id, $noPin->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجه', 'sort' => 'price_desc']))->toBe([$noPin->id, $fridge->id, $small->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجه', 'sort' => 'nearest', 'lat' => 30.3705, 'lng' => 30.5085, 'radius_m' => 20000]))->toBe([$fridge->id, $small->id]);
});

// ---------------------------------------------------------------- any engine

it('searches every list through Scout\'s collection engine too, with the same filters and no unpublished row', function (): void {
    config(['scout.driver' => 'collection']);
    resolve(EngineManager::class)->forgetDrivers();
    expect(resolve(EngineManager::class)->engine())->toBeInstanceOf(CollectionEngine::class);

    $trade = Trade::factory()->create(['name_ar' => 'سباك', 'name_en' => 'Plumber']);
    $category = PlaceCategory::factory()->create(['name_ar' => 'صيدليات', 'name_en' => 'Pharmacies']);

    $rent = qProperty('شقة للإيجار', ['purpose' => PropertyPurpose::Rent, 'rent_period' => 'monthly', 'price' => Money::of(5000, 'EGP')]);
    $sale = qProperty('شقة للبيع');
    qProperty('محل تجاري');
    Property::factory()->inStatus(ContentStatus::Draft)->create(['title' => 'شقة مسودة']);
    $plumber = qCraftsman('الأسطى محمود', $trade);
    Provider::factory()->inStatus(ContentStatus::PendingReview)->withTrade($trade)->create();
    $pharmacy = qPlace('صيدلية الشفاء', $category);
    Place::factory()->inStatus(ContentStatus::Archived)->create(['name' => 'صيدلية مقفولة']);
    $fridge = qItem('ثلاجة شارب');
    UsedItem::factory()->inStatus(ContentStatus::Sold)->create(['title' => 'ثلاجة اتباعت']);

    // This engine has no relevance of its own: it answers the newest first. Spelling forms still
    // meet, because what is searched is the normalized text and the normalized term.
    expect(searchedIds('properties', ['q' => 'شقّة']))->toBe([$sale->id, $rent->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'purpose' => 'rent']))->toBe([$rent->id])
        ->and(searchedIds('properties', ['q' => 'شقه', 'sort' => 'price_asc']))->toBe([$rent->id, $sale->id])
        ->and(searchedIds('properties', ['q' => 'في']))->toBe([])
        ->and(searchedIds('providers', ['q' => 'سباك']))->toBe([$plumber->id])
        ->and(searchedIds('places', ['q' => 'صيدلية']))->toBe([$pharmacy->id])
        ->and(searchedIds('used-items', ['q' => 'ثلاجة']))->toBe([$fridge->id]);

    $everything = $this->getJson('/api/v1/search?'.http_build_query(['q' => 'شقة']))->assertOk();
    expect($everything->json('data.properties.items.*.id'))->toBe([$sale->id, $rent->id])
        ->and($everything->json('data.providers.items'))->toBe([]);
});
