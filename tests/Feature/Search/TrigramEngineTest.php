<?php

declare(strict_types=1);

use App\Domains\CityGuide\Models\GuideEntry;
use App\Domains\CityGuide\Models\NewsItem;
use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Enums\PropertyPurpose;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Search\Support\SearchableModels;
use App\Domains\Services\Models\Provider;
use App\Support\Search\LimitsSearch;
use App\Support\Search\TrigramEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Laravel\Scout\EngineManager;

beforeEach(function (): void {
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create();
});

/**
 * A published property of the test city with this title.
 *
 * @param  array<string, mixed>  $attributes
 */
function searchedProperty(string $title, array $attributes = []): Property
{
    return Property::factory()->published()->recycle(test()->city)->recycle(test()->district)
        ->create(['title' => $title, 'description' => 'وصف', ...$attributes]);
}

/**
 * @return list<string>
 */
function foundTitles(string $term): array
{
    return Property::search($term)->get()->pluck('title')->all();
}

it('is the engine Scout uses by default', function (): void {
    expect(config('scout.driver'))->toBe('pgtrgm')
        ->and(resolve(EngineManager::class)->engine())->toBeInstanceOf(TrigramEngine::class)
        ->and(new Property()->searchableUsing())->toBeInstanceOf(TrigramEngine::class);
});

it('finds a word however it is spelled, and with a typo', function (string $term): void {
    searchedProperty('شقّة للإيجار في الحي الثاني');
    searchedProperty('محل تجاري على شارع رئيسي');

    expect(foundTitles($term))->toBe(['شقّة للإيجار في الحي الثاني']);
})->with([
    'as stored' => 'شقة',
    'haa for taa marbuta' => 'شقه',
    'with a shadda' => 'شقّة',
    'with the article' => 'الشقة',
    'two letters swapped' => 'ايجرا',
    'a letter missing' => 'ايجر',
    'a hamza form' => 'إيجار',
    'two words in the other order' => 'ايجار شقه',
]);

it('does not find unrelated words', function (string $term): void {
    searchedProperty('شقة للإيجار في الحي الثاني');

    expect(foundTitles($term))->toBe([]);
})->with(['سباك', 'مطعم', 'صيدليه']);

it('leaves short words out of the term, so they match nothing by themselves', function (): void {
    // Before step 2.6, منزل matched every text that held من (DECISIONS 39).
    searchedProperty('شقة قريبة من الجامعة في السادات');
    $house = searchedProperty('منزل مستقل بحديقة');

    expect(Property::query()->whereKeyNot($house->id)->value('search_text'))->toBe('شقه قريبه الجامعه جامعه السادات سادات وصف')
        ->and(foundTitles('منزل'))->toBe(['منزل مستقل بحديقة'])
        ->and(foundTitles('فيللا'))->toBe([])
        ->and(foundTitles('من'))->toBe([])
        ->and(foundTitles('في من لا'))->toBe([])
        ->and(Property::search('من')->raw())->toBe(['keys' => [], 'total' => 0]);
});

it('finds nothing for an empty term, never everything', function (string $term): void {
    searchedProperty('شقة للإيجار');

    expect(foundTitles($term))->toBe([])
        ->and(Property::search($term)->paginate(10)->total())->toBe(0);
})->with(['', '   ', '؟!', 'في']);

it('ranks the closest match first, then the newest', function (): void {
    $typo = searchedProperty('شقه للايجار');
    $older = searchedProperty('شقة مفروشة');
    $newer = searchedProperty('شقة بحري');
    searchedProperty('محل تجاري');

    // The exact word scores 1, twice; شقق (the plural) would score less than both.
    $plural = searchedProperty('شقق للبيع');

    expect(Property::search('شقه')->keys()->all())->toBe([$newer->id, $older->id, $typo->id, $plural->id]);
});

it('finds the rows that match the most words of the term', function (): void {
    $rent = searchedProperty('شقة للإيجار 3 غرف');
    $sale = searchedProperty('شقة للبيع 3 غرف');
    $shop = searchedProperty('محل للإيجار');

    // All words match one row: only the rows that match them all.
    expect(Property::search('شقه ايجار')->keys()->all())->toBe([$rent->id])
        // No row holds فاخرة: the rows that match the other word, all of them.
        ->and(Property::search('شقه فاخره')->keys()->all())->toBe([$sale->id, $rent->id])
        ->and(Property::search('ايجار')->keys()->all())->toBe([$shop->id, $rent->id]);
});

it('says how many rows matched, beyond the ones it returns', function (): void {
    foreach (range(1, 7) as $number) {
        searchedProperty("شقة رقم {$number}");
    }
    searchedProperty('محل');

    $builder = Property::search('شقه')->take(3);
    $raw = $builder->raw();

    expect($raw['keys'])->toHaveCount(3)
        ->and($raw['total'])->toBe(7)
        ->and(resolve(EngineManager::class)->engine()->getTotalCount($raw))->toBe(7);
});

it('pages through Scout, the total on every page', function (): void {
    $properties = collect(range(1, 5))->map(fn (int $number): Property => searchedProperty("شقة رقم {$number}"));

    $first = Property::search('شقه')->paginate(2, 'page', 1);
    $third = Property::search('شقه')->paginate(2, 'page', 3);
    $beyond = Property::search('شقه')->paginate(2, 'page', 9);

    expect($first->total())->toBe(5)
        ->and($first->pluck('id')->all())->toBe([$properties[4]->id, $properties[3]->id])
        ->and($third->pluck('id')->all())->toBe([$properties[0]->id])
        ->and($beyond->total())->toBe(5)
        ->and($beyond->items())->toBe([]);
});

it('applies Scout\'s where, whereIn, whereNotIn and query callback in the search itself', function (): void {
    $elsewhere = District::factory()->for($this->city)->create();
    $rent = searchedProperty('شقة للإيجار', ['purpose' => PropertyPurpose::Rent, 'rent_period' => 'monthly', 'bedrooms' => 2]);
    $sale = searchedProperty('شقة للبيع', ['purpose' => PropertyPurpose::Sale, 'rent_period' => null, 'bedrooms' => 3]);
    $far = searchedProperty('شقة بعيدة', ['purpose' => PropertyPurpose::Sale, 'rent_period' => null, 'bedrooms' => 4, 'district_id' => $elsewhere->id]);

    expect(Property::search('شقه')->where('purpose', 'rent')->keys()->all())->toBe([$rent->id])
        ->and(Property::search('شقه')->whereIn('district_id', [$elsewhere->id])->keys()->all())->toBe([$far->id])
        ->and(Property::search('شقه')->whereNotIn('district_id', [$elsewhere->id])->keys()->all())->toBe([$sale->id, $rent->id])
        ->and(Property::search('شقه')->query(fn (Builder $query) => $query->where('bedrooms', '>=', 3))->keys()->all())->toBe([$far->id, $sale->id])
        // The total counts what the filters leave, and the callback also shapes the models read.
        ->and(Property::search('شقه')->query(fn (Builder $query) => $query->where('bedrooms', '>=', 3))->take(1)->raw()['total'])->toBe(2)
        ->and(Property::search('شقه')->query(fn (Builder $query) => $query->where('bedrooms', '>=', 3)->with('district'))->get()->every(fn (Property $property): bool => $property->relationLoaded('district')))->toBeTrue();
});

it('orders equal matches by what the callback or the builder asks, after the similarity', function (): void {
    $small = searchedProperty('شقة', ['area_m2' => 80]);
    $large = searchedProperty('شقة', ['area_m2' => 200]);
    $medium = searchedProperty('شقة', ['area_m2' => 120]);
    $close = searchedProperty('شقق', ['area_m2' => 500]);

    expect(Property::search('شقه')->orderBy('area_m2', 'desc')->keys()->all())->toBe([$large->id, $medium->id, $small->id, $close->id])
        ->and(Property::search('شقه')->query(fn (Builder $query) => $query->orderByRaw('area_m2 * ? asc', [1]))->keys()->all())->toBe([$small->id, $medium->id, $large->id, $close->id]);
});

it('returns models in the search\'s order through get, first and cursor', function (): void {
    $older = searchedProperty('شقة قديمة');
    $newer = searchedProperty('شقة جديدة');

    expect(Property::search('شقه')->get()->modelKeys())->toBe([$newer->id, $older->id])
        ->and(Property::search('شقه')->first()?->id)->toBe($newer->id)
        ->and(Property::search('شقه')->cursor()->map(fn (Property $property): string => $property->id)->all())->toBe([$newer->id, $older->id]);
});

it('uses the threshold of the configuration, for the search only', function (): void {
    searchedProperty('شقة للإيجار');
    $before = DB::selectOne("select current_setting('pg_trgm.strict_word_similarity_threshold') as value")->value;

    // ايجرا is 0.33 like ايجار: found at 0.25, not at 0.5.
    expect(foundTitles('ايجرا'))->toHaveCount(1);

    config(['awez.search.similarity_threshold' => 0.5]);
    resolve(EngineManager::class)->forgetDrivers();

    expect(foundTitles('ايجرا'))->toBe([])
        // The session's own setting is as it was: the engine sets it for its transaction alone.
        ->and(DB::selectOne("select current_setting('pg_trgm.strict_word_similarity_threshold') as value")->value)->toBe($before);
});

it('keeps no index, so indexing calls change nothing', function (): void {
    $property = searchedProperty('شقة للإيجار');
    $engine = resolve(EngineManager::class)->engine();

    $engine->update($property->newCollection([$property]));
    $engine->delete($property->newCollection([$property]));
    $engine->flush($property);
    $property->searchable();
    $property->unsearchable();

    expect($engine->createIndex('properties'))->toBeNull()
        ->and($engine->deleteIndex('properties'))->toBeNull()
        ->and(foundTitles('شقه'))->toBe(['شقة للإيجار']);
});

it('never finds a row that is not open to search', function (string $model, Closure $open, Closure $closed): void {
    /** @var Model $found */
    $found = $open();
    $hidden = collect($closed())->flatten();

    expect($model::search('الاختبار')->keys()->all())->toBe([$found->getKey()])
        ->and($model::search('الاختبار')->get()->modelKeys())->toBe([$found->getKey()])
        ->and($hidden)->not->toBeEmpty();
})->with([
    'properties: published only' => [
        Property::class,
        fn (): Property => Property::factory()->published()->create(['title' => 'عقار الاختبار']),
        fn (): array => array_map(fn (ContentStatus $status): Property => Property::factory()->inStatus($status)->create(['title' => 'عقار الاختبار']), unpublishedStatuses()),
    ],
    'craftsmen: published only' => [
        Provider::class,
        fn (): Provider => Provider::factory()->published()->create(['display_name' => 'أسطى الاختبار']),
        fn (): array => array_map(fn (ContentStatus $status): Provider => Provider::factory()->inStatus($status)->create(['display_name' => 'أسطى الاختبار']), unpublishedStatuses()),
    ],
    'places: published only' => [
        Place::class,
        fn (): Place => Place::factory()->published()->create(['name' => 'محل الاختبار']),
        fn (): array => array_map(fn (ContentStatus $status): Place => Place::factory()->inStatus($status)->create(['name' => 'محل الاختبار']), unpublishedStatuses()),
    ],
    'used items: published only' => [
        UsedItem::class,
        fn (): UsedItem => UsedItem::factory()->published()->create(['title' => 'كرسي الاختبار']),
        fn (): array => array_map(fn (ContentStatus $status): UsedItem => UsedItem::factory()->inStatus($status)->create(['title' => 'كرسي الاختبار']), unpublishedStatuses()),
    ],
    'requests: open and not expired' => [
        ServiceRequest::class,
        fn (): ServiceRequest => ServiceRequest::factory()->create(['body' => 'طلب الاختبار', 'status' => RequestStatus::Open, 'expires_at' => now()->addDay()]),
        fn (): array => [
            ServiceRequest::factory()->create(['body' => 'طلب الاختبار', 'status' => RequestStatus::Closed, 'expires_at' => now()->addDay()]),
            ServiceRequest::factory()->create(['body' => 'طلب الاختبار', 'status' => RequestStatus::Expired, 'expires_at' => now()->subDay()]),
            ServiceRequest::factory()->create(['body' => 'طلب الاختبار', 'status' => RequestStatus::Open, 'expires_at' => now()->subMinute()]),
        ],
    ],
    'guide entries: published only' => [
        GuideEntry::class,
        fn (): GuideEntry => GuideEntry::factory()->create(['title' => 'دليل الاختبار', 'is_published' => true]),
        fn (): array => [GuideEntry::factory()->create(['title' => 'دليل الاختبار', 'is_published' => false])],
    ],
    'news: published only' => [
        NewsItem::class,
        fn (): NewsItem => NewsItem::factory()->create(['title' => 'خبر الاختبار', 'is_published' => true, 'published_at' => now()]),
        fn (): array => [NewsItem::factory()->create(['title' => 'خبر الاختبار', 'is_published' => false, 'published_at' => null])],
    ],
]);

it('gives every searchable model the same answer as a query and as a row', function (string $model): void {
    $instance = new $model;

    expect($instance)->toBeInstanceOf(LimitsSearch::class)
        ->and($instance->toSearchableArray())->toHaveKeys(['search_text'])
        ->and(array_keys($instance->toSearchableArray()))->toBe(['search_text']);
})->with(SearchableModels::ALL);

it('agrees, row by row, on which rows a search may return', function (string $model, Closure $rows): void {
    $rows();

    $query = $model::query();
    new $model()->limitSearch($query);
    $byQuery = $query->pluck('id')->sort()->values()->all();
    $byRow = $model::query()->get()->filter(fn (Model $row): bool => $row->shouldBeSearchable())->pluck('id')->sort()->values()->all();

    expect($byQuery)->toBe($byRow)->not->toBeEmpty()
        ->and(count($byRow))->toBeLessThan($model::query()->count());
})->with([
    [Property::class, fn (): array => array_map(fn (ContentStatus $status) => Property::factory()->inStatus($status)->create(), ContentStatus::cases())],
    [Provider::class, fn (): array => array_map(fn (ContentStatus $status) => Provider::factory()->inStatus($status)->create(), array_filter(ContentStatus::cases(), fn (ContentStatus $status): bool => ! in_array($status, [ContentStatus::Sold, ContentStatus::Rented], true)))],
    [Place::class, fn (): array => array_map(fn (ContentStatus $status) => Place::factory()->inStatus($status)->create(), array_filter(ContentStatus::cases(), fn (ContentStatus $status): bool => ! in_array($status, [ContentStatus::Sold, ContentStatus::Rented], true)))],
    [UsedItem::class, fn (): array => array_map(fn (ContentStatus $status) => UsedItem::factory()->inStatus($status)->create(), array_filter(ContentStatus::cases(), fn (ContentStatus $status): bool => $status !== ContentStatus::Rented))],
    [ServiceRequest::class, fn (): array => [
        ServiceRequest::factory()->create(['status' => RequestStatus::Open, 'expires_at' => now()->addDay()]),
        ServiceRequest::factory()->create(['status' => RequestStatus::Open, 'expires_at' => now()->subMinute()]),
        ServiceRequest::factory()->create(['status' => RequestStatus::Closed, 'expires_at' => now()->addDay()]),
    ]],
    [GuideEntry::class, fn (): array => [GuideEntry::factory()->create(['is_published' => true]), GuideEntry::factory()->create(['is_published' => false])]],
    [NewsItem::class, fn (): array => [NewsItem::factory()->create(['is_published' => true, 'published_at' => now()]), NewsItem::factory()->create(['is_published' => false, 'published_at' => null])]],
]);

/**
 * @return list<ContentStatus>
 */
function unpublishedStatuses(): array
{
    return [ContentStatus::Draft, ContentStatus::PendingReview, ContentStatus::Paused, ContentStatus::Rejected, ContentStatus::Archived];
}
