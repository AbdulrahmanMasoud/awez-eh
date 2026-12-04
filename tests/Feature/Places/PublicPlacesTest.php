<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Media\Actions\AddImage;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Actions\ShowPlacesOptions;
use App\Domains\Places\Models\OpeningHour;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Places\Models\PlaceClaim;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\Places\Models\PlaceOffer;
use App\Support\Geo\Point;
use App\Support\PhoneNumber;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Images;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create(['name_ar' => 'الحي الثاني']);
    $this->restaurants = PlaceCategory::factory()->create(['name_ar' => 'مطاعم', 'name_en' => 'Restaurants', 'slug' => 'restaurants', 'icon' => 'utensils', 'sort_order' => 1]);
    $this->grills = PlaceCategory::factory()->create(['parent_id' => $this->restaurants->id, 'name_ar' => 'مشويات', 'name_en' => 'Grills', 'slug' => 'grills', 'icon' => 'flame', 'sort_order' => 1]);
    $this->pharmacies = PlaceCategory::factory()->create(['name_ar' => 'صيدليات', 'name_en' => 'Pharmacies', 'slug' => 'pharmacies', 'icon' => 'pill', 'sort_order' => 2]);
    $this->centre = new Point(30.3705, 30.5085);
    // Friday 2026-12-04, 13:00 in Cairo (UTC+2).
    $this->travelTo(CarbonImmutable::parse('2026-12-04 11:00:00', 'UTC'));
});

/**
 * A published place in the test city, with no owner unless one is given.
 *
 * @param  array<string, mixed>  $attributes
 */
function publicPlace(array $attributes = [], ?PlaceCategory $category = null): Place
{
    return Place::factory()
        ->recycle(test()->city)
        ->recycle(test()->district)
        ->for($category ?? test()->pharmacies, 'category')
        ->unclaimed()
        ->published()
        ->create(['location' => test()->centre, ...$attributes]);
}

/**
 * @param  list<array{int, string, string}>  $shifts
 */
function withHours(Place $place, array $shifts): Place
{
    foreach ($shifts as [$weekday, $opens, $closes]) {
        OpeningHour::factory()->for($place)->create(['weekday' => $weekday, 'opens_at' => $opens, 'closes_at' => $closes]);
    }

    return $place;
}

/**
 * @return list<string> the ids GET /places answers with, in order
 */
function listedPlaces(string $query = ''): array
{
    return test()->getJson('/api/v1/places'.($query === '' ? '' : "?{$query}"))->assertOk()->json('data.*.id');
}

it('lists published places only', function (): void {
    $published = publicPlace();

    foreach ([ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected, ContentStatus::Archived] as $status) {
        Place::factory()->recycle($this->city)->recycle($this->district)->recycle($this->pharmacies)->inStatus($status)->create();
    }

    expect(listedPlaces())->toBe([$published->id]);
});

it('shows a place as residents see it: its own numbers, the exact pin, hours, items in groups and running offers', function (): void {
    $owner = User::factory()->withPhone('01055555555')->create();
    $place = withHours(publicPlace([
        'user_id' => $owner->id, 'name' => 'مشويات الحاتي', 'description' => 'مشويات على الفحم.', 'address_note' => 'بجوار البنك الأهلي',
        'location' => new Point(30.370512, 30.508537), 'delivers' => true,
        'phone' => PhoneNumber::fromMobileOrLandline('0482601234'), 'whatsapp' => PhoneNumber::from('01012345678'),
    ], $this->grills), [[5, '12:00', '02:00'], [6, '12:00', '02:00']]);
    app(AddImage::class)->handle($place, Place::LOGO, Images::file(Images::jpeg()));
    app(AddImage::class)->handle($place, Place::PHOTOS, Images::file(Images::jpeg()));
    $kofta = PlaceItem::factory()->for($place)->create(['name' => 'ربع كفتة', 'section' => 'مشويات', 'price' => Money::of('120.50', 'EGP'), 'sort_order' => 2]);
    PlaceItem::factory()->for($place)->create(['name' => 'عصير مانجو', 'section' => 'مشروبات', 'price' => null, 'is_available' => false, 'sort_order' => 3]);
    PlaceItem::factory()->for($place)->create(['name' => 'نص فرخة', 'section' => 'مشويات', 'price' => Money::of(140, 'EGP'), 'sort_order' => 1]);
    app(AddImage::class)->handle($kofta, PlaceItem::PHOTO, Images::file(Images::jpeg()));
    $running = PlaceOffer::factory()->for($place)->create(['title' => 'خصم ٢٠٪', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(3)]);
    PlaceOffer::factory()->for($place)->create(['title' => 'عرض خلص', 'starts_at' => now()->subDays(9), 'ends_at' => now()->subDay()]);
    PlaceOffer::factory()->for($place)->create(['title' => 'عرض لسه', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(4)]);

    $response = $this->getJson("/api/v1/places/{$place->id}")->assertOk();

    $response
        ->assertJsonPath('data.name', 'مشويات الحاتي')
        ->assertJsonPath('data.category', ['id' => $this->grills->id, 'slug' => 'grills', 'name' => 'مشويات', 'icon' => 'flame', 'parent' => ['id' => $this->restaurants->id, 'slug' => 'restaurants', 'name' => 'مطاعم']])
        ->assertJsonPath('data.district', ['id' => $this->district->id, 'name' => 'الحي الثاني'])
        ->assertJsonPath('data.address_note', 'بجوار البنك الأهلي')
        // A business address is public: exact, not rounded (DECISIONS 128).
        ->assertJsonPath('data.location', ['lat' => 30.370512, 'lng' => 30.508537, 'exact' => true])
        ->assertJsonPath('data.phone', '+20482601234')
        ->assertJsonPath('data.whatsapp', '+201012345678')
        ->assertJsonPath('data.whatsapp_url', 'https://wa.me/201012345678')
        ->assertJsonPath('data.delivers', true)
        ->assertJsonPath('data.cover', null)
        ->assertJsonCount(1, 'data.photos')
        ->assertJsonPath('data.claimable', false)
        ->assertJsonPath('data.has_offers', true)
        ->assertJsonPath('data.hours', [['weekday' => 5, 'opens_at' => '12:00', 'closes_at' => '02:00'], ['weekday' => 6, 'opens_at' => '12:00', 'closes_at' => '02:00']])
        ->assertJsonPath('data.items.0.section', 'مشويات')
        ->assertJsonPath('data.items.0.items.0.name', 'نص فرخة')
        ->assertJsonPath('data.items.0.items.0.price', ['amount' => '140.00', 'currency' => 'EGP'])
        ->assertJsonPath('data.items.0.items.1.name', 'ربع كفتة')
        ->assertJsonPath('data.items.0.items.1.price', ['amount' => '120.50', 'currency' => 'EGP'])
        ->assertJsonPath('data.items.1.section', 'مشروبات')
        ->assertJsonPath('data.items.1.items.0.price', null)
        ->assertJsonPath('data.items.1.items.0.is_available', false)
        ->assertJsonCount(1, 'data.offers')
        ->assertJsonPath('data.offers.0.id', $running->id)
        ->assertJsonPath('data.offers.0.title', 'خصم ٢٠٪')
        ->assertJsonMissingPath('data.status')
        ->assertJsonMissingPath('data.user_id');

    expect($response->json('data.logo.thumb_url'))->toBeString()
        ->and($response->json('data.items.0.items.1.photo.thumb_url'))->toBeString()
        ->and($response->json('data.items.0.items.0.photo'))->toBeNull()
        ->and(array_keys($response->json('data.offers.0')))->toBe(['id', 'title', 'description', 'starts_at', 'ends_at', 'photo']);
});

it('says whether a place is open and when that changes, in Cairo time and in the reader\'s language', function (array $shifts, string $now, array $opening): void {
    $this->travelTo(CarbonImmutable::parse($now, 'Africa/Cairo'));
    $place = withHours(publicPlace(), $shifts);

    $this->getJson("/api/v1/places/{$place->id}")->assertOk()->assertJsonPath('data.opening', $opening);
})->with([
    'open, closes tonight' => [[[5, '09:00', '23:00']], '2026-12-04 13:00', ['is_open' => true, 'always_open' => false, 'open_until' => '2026-12-04T21:00:00Z', 'opens_at_next' => null, 'label' => 'يقفل 11:00 م']],
    'open past midnight' => [[[5, '12:00', '02:00']], '2026-12-05 00:30', ['is_open' => true, 'always_open' => false, 'open_until' => '2026-12-05T00:00:00Z', 'opens_at_next' => null, 'label' => 'يقفل 2:00 ص']],
    'in the midday break' => [[[5, '10:00', '15:00'], [5, '17:00', '23:00']], '2026-12-04 16:00', ['is_open' => false, 'always_open' => false, 'open_until' => null, 'opens_at_next' => '2026-12-04T15:00:00Z', 'label' => 'يفتح 5:00 م']],
    'closed until tomorrow' => [[[5, '09:00', '12:00'], [6, '09:00', '12:00']], '2026-12-04 13:00', ['is_open' => false, 'always_open' => false, 'open_until' => null, 'opens_at_next' => '2026-12-05T07:00:00Z', 'label' => 'يفتح بكرة 9:00 ص']],
    'closed until Sunday' => [[[0, '09:30', '12:00']], '2026-12-04 13:00', ['is_open' => false, 'always_open' => false, 'open_until' => null, 'opens_at_next' => '2026-12-06T07:30:00Z', 'label' => 'يفتح الأحد 9:30 ص']],
    'open around the clock' => [array_map(fn (int $day): array => [$day, '00:00', '00:00'], range(0, 6)), '2026-12-04 13:00', ['is_open' => true, 'always_open' => true, 'open_until' => null, 'opens_at_next' => null, 'label' => 'مفتوح 24 ساعة']],
    'no hours entered' => [[], '2026-12-04 13:00', ['is_open' => null, 'always_open' => false, 'open_until' => null, 'opens_at_next' => null, 'label' => null]],
]);

it('writes the next change in English for an English reader', function (): void {
    $place = withHours(publicPlace(), [[6, '09:00', '12:00']]);

    $this->getJson("/api/v1/places/{$place->id}", ['Accept-Language' => 'en'])->assertOk()->assertJsonPath('data.opening.label', 'Opens tomorrow 9:00 AM');
});

it('answers 404 for a place that is not published or does not exist', function (): void {
    $pending = Place::factory()->create();
    $unowned = Place::factory()->unclaimed()->create();

    $this->getJson("/api/v1/places/{$pending->id}")->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->getJson("/api/v1/places/{$unowned->id}")->assertNotFound();
    $this->getJson("/api/v1/places/{$pending->id}/items")->assertNotFound();
    $this->getJson("/api/v1/places/{$pending->id}/offers")->assertNotFound();
    $this->getJson('/api/v1/places/019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d')->assertNotFound();
    $this->getJson('/api/v1/places/not-an-id')->assertNotFound();
});

it('pages through places by cursor, without repeating or skipping', function (): void {
    $ids = collect(range(1, 45))->map(fn (): string => publicPlace()->id)->sortDesc()->values()->all();

    $first = $this->getJson('/api/v1/places')->assertOk()->assertJsonCount(20, 'data');
    $second = $this->getJson('/api/v1/places?cursor='.$first->json('meta.next_cursor'))->assertOk()->assertJsonCount(20, 'data');
    $third = $this->getJson('/api/v1/places?cursor='.$second->json('meta.next_cursor'))->assertOk()->assertJsonCount(5, 'data');

    expect([...$first->json('data.*.id'), ...$second->json('data.*.id'), ...$third->json('data.*.id')])->toBe($ids)
        ->and($third->json('meta.next_cursor'))->toBeNull();
});

it('filters by category, a parent including its subcategories', function (): void {
    $grill = publicPlace([], $this->grills);
    $restaurant = publicPlace([], $this->restaurants);
    $pharmacy = publicPlace([], $this->pharmacies);

    expect(listedPlaces("category_id={$this->restaurants->id}"))->toEqualCanonicalizing([$grill->id, $restaurant->id])
        ->and(listedPlaces("category_id={$this->grills->id}"))->toBe([$grill->id])
        ->and(listedPlaces("category_id={$this->pharmacies->id}"))->toBe([$pharmacy->id])
        ->and(listedPlaces('category_id=019ac2f1-7a3e-7d10-9b2c-4e5f6a7b8c9d'))->toBe([]);
});

it('filters by district and by delivery', function (): void {
    $other = District::factory()->for($this->city)->create();
    $here = publicPlace(['delivers' => true]);
    $there = publicPlace(['district_id' => $other->id, 'delivers' => false]);

    expect(listedPlaces("district_id={$other->id}"))->toBe([$there->id])
        ->and(listedPlaces('delivers=true'))->toBe([$here->id])
        ->and(listedPlaces('delivers=false'))->toBe([$there->id])
        ->and(listedPlaces('delivers=0'))->toBe([$there->id]);
});

it('filters by "open now" at the moment of the request, in the database', function (string $now, array $open): void {
    $this->travelTo(CarbonImmutable::parse($now, 'Africa/Cairo'));
    $places = [
        'pharmacy' => withHours(publicPlace(), array_map(fn (int $day): array => [$day, '00:00', '00:00'], range(0, 6))),
        'restaurant' => withHours(publicPlace(), array_map(fn (int $day): array => [$day, '12:00', '02:00'], range(0, 6))),
        'shop' => withHours(publicPlace(), [[5, '10:00', '15:00'], [5, '17:00', '23:00'], [6, '10:00', '15:00']]),
        'no hours' => publicPlace(),
    ];

    $expected = array_map(fn (string $name): string => $places[$name]->id, $open);

    expect(listedPlaces('open_now=true'))->toEqualCanonicalizing($expected)
        ->and(listedPlaces('open_now=false'))->toHaveCount(4)
        ->and(listedPlaces())->toHaveCount(4);

    // What the list says about each place agrees with the filter.
    $flags = collect($this->getJson('/api/v1/places')->json('data'))->pluck('opening.is_open', 'id');
    expect($flags->filter(fn (?bool $isOpen): bool => $isOpen === true)->keys()->all())->toEqualCanonicalizing($expected)
        ->and($flags[$places['no hours']->id])->toBeNull();
})->with([
    'Friday morning' => ['2026-12-04 10:30', ['pharmacy', 'shop']],
    'Friday in the shop\'s break' => ['2026-12-04 16:00', ['pharmacy', 'restaurant']],
    'Friday evening' => ['2026-12-04 21:00', ['pharmacy', 'restaurant', 'shop']],
    'past midnight' => ['2026-12-05 01:30', ['pharmacy', 'restaurant']],
    'before dawn' => ['2026-12-05 04:00', ['pharmacy']],
]);

it('filters by an offer running now', function (): void {
    $running = publicPlace();
    PlaceOffer::factory()->for($running)->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    $ended = publicPlace();
    PlaceOffer::factory()->for($ended)->create(['starts_at' => now()->subDays(3), 'ends_at' => now()->subSecond()]);
    $later = publicPlace();
    PlaceOffer::factory()->for($later)->create(['starts_at' => now()->addMinute(), 'ends_at' => now()->addDay()]);
    publicPlace();

    expect(listedPlaces('has_offers=true'))->toBe([$running->id]);

    $this->getJson('/api/v1/places')->assertOk()
        ->assertJsonPath('data.3.id', $running->id)
        ->assertJsonPath('data.3.has_offers', true)
        ->assertJsonPath('data.2.has_offers', false)
        ->assertJsonMissingPath('data.3.offers')
        ->assertJsonMissingPath('data.3.items');
});

it('keeps the places within the radius of a point, 5 km unless asked, 20 km at most', function (): void {
    $near = publicPlace(['location' => new Point(30.3750, 30.5085)]);     // about 500 m north
    $far = publicPlace(['location' => new Point(30.4425, 30.5085)]);      // about 8 km north
    publicPlace(['location' => new Point(30.6405, 30.5085)]);             // about 30 km north

    expect(listedPlaces('lat=30.3705&lng=30.5085'))->toBe([$near->id])
        ->and(listedPlaces('lat=30.3705&lng=30.5085&radius_m=10000'))->toEqualCanonicalizing([$near->id, $far->id])
        ->and(listedPlaces('lat=30.3705&lng=30.5085&radius_m=20000'))->toEqualCanonicalizing([$near->id, $far->id]);

    $this->getJson('/api/v1/places?lat=30.3705&lng=30.5085&radius_m=20001')->assertUnprocessable()->assertJsonValidationErrors('radius_m');
    $this->getJson('/api/v1/places?lat=30.3705')->assertUnprocessable()->assertJsonValidationErrors('lng');
});

it('sorts by newest, by name and by distance', function (): void {
    $beta = publicPlace(['name' => 'بيتزا نابولي', 'location' => new Point(30.3800, 30.5085)]);
    $alpha = publicPlace(['name' => 'الأمين', 'location' => new Point(30.3990, 30.5085)]);
    $gamma = publicPlace(['name' => 'صيدلية الشفاء', 'location' => new Point(30.3710, 30.5085)]);

    expect(listedPlaces())->toBe([$gamma->id, $alpha->id, $beta->id])
        ->and(listedPlaces('sort=newest'))->toBe([$gamma->id, $alpha->id, $beta->id])
        ->and(listedPlaces('sort=name'))->toBe([$alpha->id, $beta->id, $gamma->id])
        ->and(listedPlaces('sort=nearest&lat=30.3705&lng=30.5085&radius_m=20000'))->toBe([$gamma->id, $beta->id, $alpha->id]);

    $nearest = $this->getJson('/api/v1/places?sort=nearest&lat=30.3705&lng=30.5085&radius_m=20000')->assertOk();
    expect($nearest->json('data.0.distance_m'))->toBeInt()->toBeLessThan(100)
        ->and($nearest->json('data.2.distance_m'))->toBeGreaterThan(3000);

    $this->getJson('/api/v1/places?sort=nearest')->assertUnprocessable()->assertJsonValidationErrors(['lat', 'lng']);
    $this->getJson('/api/v1/places?sort=cheapest')->assertUnprocessable()->assertJsonValidationErrors('sort');
});

it('pages by name and by distance without repeating', function (string $query): void {
    foreach (range(1, 25) as $index) {
        publicPlace(['name' => 'محل '.str_pad((string) ($index % 7), 2, '0', STR_PAD_LEFT), 'location' => new Point(30.3705 + $index * 0.0005, 30.5085)]);
    }

    $first = $this->getJson("/api/v1/places?{$query}")->assertOk()->assertJsonCount(20, 'data');
    $second = $this->getJson("/api/v1/places?{$query}&cursor=".$first->json('meta.next_cursor'))->assertOk()->assertJsonCount(5, 'data');

    expect(array_unique([...$first->json('data.*.id'), ...$second->json('data.*.id')]))->toHaveCount(25);
})->with(['name' => ['sort=name'], 'nearest' => ['sort=nearest&lat=30.3705&lng=30.5085&radius_m=20000']]);

it('reads each order of published places from its partial index', function (string $order, string $index): void {
    $indexes = DB::table('pg_indexes')->where('tablename', 'places')->pluck('indexdef', 'indexname');

    expect($indexes[$index] ?? null)->toContain("({$order})")->toContain("WHERE ((status)::text = 'published'::text)");
})->with([
    'newest' => ['id', 'places_published_newest_index'],
    'name' => ['name, id', 'places_published_name_index'],
]);

it('gives the options: the active categories as a tree with icons, and the districts, cached', function (): void {
    PlaceCategory::factory()->create(['name_ar' => 'قديم', 'slug' => 'old', 'is_active' => false]);
    PlaceCategory::factory()->create(['parent_id' => $this->restaurants->id, 'slug' => 'closed-kind', 'is_active' => false]);

    $this->getJson('/api/v1/places/options')->assertOk()
        ->assertJsonCount(2, 'data.categories')
        ->assertJsonPath('data.categories.0', [
            'id' => $this->restaurants->id, 'slug' => 'restaurants', 'name_ar' => 'مطاعم', 'name_en' => 'Restaurants', 'icon' => 'utensils',
            'children' => [['id' => $this->grills->id, 'slug' => 'grills', 'name_ar' => 'مشويات', 'name_en' => 'Grills', 'icon' => 'flame']],
        ])
        ->assertJsonPath('data.categories.1.slug', 'pharmacies')
        ->assertJsonPath('data.categories.1.children', [])
        ->assertJsonPath('data.districts.0.id', $this->district->id);

    expect(Cache::has(ShowPlacesOptions::CACHE_KEY))->toBeTrue();

    // An admin's change of a category or a district forgets the cache.
    $this->pharmacies->update(['name_ar' => 'صيدليات ومستلزمات']);
    $this->getJson('/api/v1/places/options')->assertJsonPath('data.categories.1.name_ar', 'صيدليات ومستلزمات');

    District::factory()->for($this->city)->create();
    $this->getJson('/api/v1/places/options')->assertJsonCount(2, 'data.districts');
});

it('lists a published place\'s items in the owner\'s order, and its running offers', function (): void {
    $place = publicPlace();
    $second = PlaceItem::factory()->for($place)->create(['sort_order' => 2]);
    $first = PlaceItem::factory()->for($place)->create(['sort_order' => 1]);
    $running = PlaceOffer::factory()->for($place)->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    PlaceOffer::factory()->for($place)->create(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);

    $this->getJson("/api/v1/places/{$place->id}/items")->assertOk()->assertJsonPath('data.*.id', [$first->id, $second->id]);
    $this->getJson("/api/v1/places/{$place->id}/offers")->assertOk()->assertJsonPath('data.*.id', [$running->id]);
});

it('says a place nobody owns can be claimed', function (): void {
    $unowned = publicPlace();
    $owned = publicPlace(['user_id' => User::factory()->create()->id]);

    $this->getJson("/api/v1/places/{$unowned->id}")->assertJsonPath('data.claimable', true);
    $this->getJson("/api/v1/places/{$owned->id}")->assertJsonPath('data.claimable', false);
});

it('never carries the owner\'s number, id or email, nor a claimant\'s, in any public answer', function (): void {
    $owner = User::factory()->withPhone('01098765432')->create(['name' => 'صاحب المكان السري', 'email' => 'place.owner@example.com']);
    $claimant = User::factory()->withPhone('01187654321')->create(['email' => 'claimant@example.com']);
    $place = withHours(publicPlace([
        'user_id' => $owner->id,
        'phone' => PhoneNumber::fromMobileOrLandline('0482601234'),
        'whatsapp' => PhoneNumber::from('01012345678'),
    ]), [[5, '09:00', '23:00']]);
    PlaceItem::factory()->for($place)->create();
    PlaceOffer::factory()->for($place)->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    PlaceClaim::factory()->for($place)->for($claimant)->rejected()->create();
    $unowned = publicPlace();
    PlaceClaim::factory()->for($unowned)->for($claimant)->create(['note' => 'ملاحظة سرية للمراجع']);

    $traces = [
        '+201098765432', '201098765432', '01098765432', '1098765432', $owner->id, 'place.owner@example.com', 'صاحب المكان السري',
        '+201187654321', '201187654321', '01187654321', '1187654321', $claimant->id, 'claimant@example.com', 'ملاحظة سرية للمراجع',
    ];

    $responses = [
        $this->getJson('/api/v1/places')->assertOk(),
        $this->getJson('/api/v1/places?sort=nearest&lat=30.3705&lng=30.5085&open_now=true')->assertOk(),
        $this->getJson("/api/v1/places/{$place->id}")->assertOk(),
        $this->getJson("/api/v1/places/{$unowned->id}")->assertOk(),
        $this->getJson("/api/v1/places/{$place->id}/items")->assertOk(),
        $this->getJson("/api/v1/places/{$place->id}/offers")->assertOk(),
        $this->getJson('/api/v1/places/options')->assertOk(),
    ];

    // Another signed-in resident sees no more than a guest.
    Sanctum::actingAs(User::factory()->create());
    $responses[] = $this->getJson("/api/v1/places/{$place->id}")->assertOk();
    $responses[] = $this->getJson('/api/v1/places')->assertOk();

    foreach ($responses as $response) {
        $body = json_encode($response->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach ($traces as $trace) {
            expect(str_contains((string) $body, $trace))->toBeFalse("a public answer carries {$trace}");
        }

        // The place's own public number is there: it is the business's, not the owner's.
        expect(str_contains((string) $response->getContent(), 'user_id'))->toBeFalse();
    }

    expect((string) $responses[2]->getContent())->toContain('+20482601234')->toContain('+201012345678');
});
