<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Search\Models\SearchedTerm;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->city = City::factory()->create();
    $this->district = District::factory()->for($this->city)->create(['name_ar' => 'الحي الثاني', 'name_en' => 'Second District']);
    $this->plumbing = Trade::factory()->create(['name_ar' => 'سباك', 'name_en' => 'Plumber', 'slug' => 'plumber', 'icon' => 'wrench', 'sort_order' => 1]);
    Trade::factory()->create(['name_ar' => 'نجار', 'name_en' => 'Carpenter', 'slug' => 'carpenter', 'sort_order' => 2]);
    Trade::factory()->create(['name_ar' => 'سباك قديم', 'name_en' => 'Old plumber', 'slug' => 'old-plumber', 'is_active' => false]);
    $this->restaurants = PlaceCategory::factory()->create(['name_ar' => 'مطاعم', 'name_en' => 'Restaurants', 'slug' => 'restaurants', 'icon' => 'utensils', 'sort_order' => 1]);
    $this->pizza = PlaceCategory::factory()->create(['parent_id' => $this->restaurants->id, 'name_ar' => 'بيتزا', 'name_en' => 'Pizza', 'slug' => 'pizza', 'icon' => 'pizza', 'sort_order' => 1]);
});

/**
 * @return array<string, mixed>
 */
function searchEverything(string $q, string $locale = 'ar'): array
{
    return test()->getJson('/api/v1/search?'.http_build_query(['q' => $q]), ['Accept-Language' => $locale])->assertOk()->json('data');
}

it('offers the trade first for سباك, then the craftsmen, each group with its total', function (): void {
    $craftsmen = Provider::factory()->count(7)->published()->recycle($this->city)->recycle($this->district)->withTrade($this->plumbing)->create();
    Provider::factory()->inStatus(ContentStatus::PendingReview)->withTrade($this->plumbing)->create();
    $item = UsedItem::factory()->published()->create(['title' => 'عدة سباك كاملة', 'description' => 'مستعملة']);

    $data = searchEverything('سباك');

    expect(array_keys($data))->toBe(['term', 'hint', 'trades', 'place_categories', 'districts', 'properties', 'providers', 'places', 'used_items'])
        ->and($data['term'])->toBe('سباك')
        ->and($data['hint'])->toBeNull()
        // The inactive trade is not offered.
        ->and($data['trades'])->toBe(['total' => 1, 'items' => [['id' => $this->plumbing->id, 'slug' => 'plumber', 'name_ar' => 'سباك', 'name_en' => 'Plumber', 'icon' => 'wrench']]])
        ->and($data['place_categories'])->toBe(['total' => 0, 'items' => []])
        ->and($data['districts'])->toBe(['total' => 0, 'items' => []])
        ->and($data['properties'])->toBe(['total' => 0, 'items' => []])
        ->and($data['providers']['total'])->toBe(7)
        ->and($data['providers']['items'])->toHaveCount(5)
        ->and(array_diff(array_column($data['providers']['items'], 'id'), $craftsmen->modelKeys()))->toBe([])
        ->and($data['places'])->toBe(['total' => 0, 'items' => []])
        ->and($data['used_items']['total'])->toBe(1)
        ->and($data['used_items']['items'][0]['id'])->toBe($item->id);
});

it('shows each kind as its own list shows it', function (): void {
    $property = Property::factory()->published()->recycle($this->city)->recycle($this->district)->create(['title' => 'محل بيتزا للبيع', 'description' => 'جاهز']);
    $place = Place::factory()->published()->unclaimed()->recycle($this->city)->recycle($this->district)->for($this->pizza, 'category')->create(['name' => 'نابولي']);
    $place->syncSearchText();
    $craftsman = Provider::factory()->published()->recycle($this->city)->recycle($this->district)->withTrade($this->plumbing)->create(['bio' => 'تركيب أفران بيتزا']);
    $item = UsedItem::factory()->published()->recycle($this->city)->recycle($this->district)->create(['title' => 'فرن بيتزا مستعمل']);

    $data = searchEverything('بيتزا');

    $listed = fn (string $list, string $id): array => collect($this->getJson("/api/v1/{$list}")->assertOk()->json('data'))->firstWhere('id', $id);

    expect($data['properties']['items'])->toBe([$listed('properties', $property->id)])
        ->and($data['places']['items'])->toBe([$listed('places', $place->id)])
        ->and($data['providers']['items'])->toBe([$listed('providers', $craftsman->id)])
        ->and($data['used_items']['items'])->toBe([$listed('used-items', $item->id)])
        // The category's own name, with its parent's shape of fields.
        ->and($data['place_categories'])->toBe(['total' => 1, 'items' => [['id' => $this->pizza->id, 'slug' => 'pizza', 'name_ar' => 'بيتزا', 'name_en' => 'Pizza', 'icon' => 'pizza']]]);
});

it('offers districts and categories by a near spelling, the article or English', function (string $q, string $group, string $name): void {
    $data = searchEverything($q);

    expect(array_column($data[$group]['items'], 'name_ar'))->toContain($name);
})->with([
    ['مطعم', 'place_categories', 'مطاعم'],
    ['restaurant', 'place_categories', 'مطاعم'],
    ['الحي الثاني', 'districts', 'الحي الثاني'],
    ['الثاني', 'districts', 'الحي الثاني'],
    ['second', 'districts', 'الحي الثاني'],
    ['سباكه', 'trades', 'سباك'],
    ['السباك', 'trades', 'سباك'],
    ['plumbr', 'trades', 'سباك'],
]);

it('returns the top five of a kind, the best first, with the total of all that match', function (): void {
    $exact = Property::factory()->published()->create(['title' => 'شقة', 'description' => 'وصف']);
    Property::factory()->count(8)->published()->create(['title' => 'شقق للبيع', 'description' => 'وصف']);

    $data = searchEverything('شقه');

    expect($data['properties']['total'])->toBe(9)
        ->and($data['properties']['items'])->toHaveCount(5)
        ->and($data['properties']['items'][0]['id'])->toBe($exact->id);
});

it('answers every group empty with a hint when nothing of the term can be compared', function (string $q): void {
    Property::factory()->published()->create(['title' => 'شقة في الحي', 'description' => 'وصف']);
    DB::enableQueryLog();

    $data = searchEverything($q);

    expect($data['term'])->toBe('')
        ->and($data['hint'])->toBe('اكتب كلمة من ٣ حروف أو أكتر.')
        ->and(array_sum(array_map(fn (string $group): int => $data[$group]['total'], ['trades', 'place_categories', 'districts', 'properties', 'providers', 'places', 'used_items'])))->toBe(0)
        // Nothing is searched, and nothing is counted.
        ->and(DB::getQueryLog())->toBe([])
        ->and(searchEverything($q, 'en')['hint'])->toBe('Type a word of 3 letters or more.');
})->with(['في', 'من لا', '!!', 'تي']);

it('needs q, of a hundred letters at most', function (): void {
    $this->getJson('/api/v1/search')->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors('q');
    $this->getJson('/api/v1/search?q=')->assertUnprocessable()->assertJsonValidationErrors('q');
    $this->getJson('/api/v1/search?'.http_build_query(['q' => str_repeat('ش', 101)]))->assertUnprocessable()->assertJsonValidationErrors('q');
    $this->getJson('/api/v1/search?'.http_build_query(['q' => ['a', 'b']]))->assertUnprocessable()->assertJsonValidationErrors('q');
});

it('counts the search once, with how much content it found', function (): void {
    // Named, so no random name or bio holds the other trade's word.
    Provider::factory()->count(2)->published()->withTrade($this->plumbing)->create(['display_name' => 'الأسطى محمود', 'bio' => null]);

    searchEverything('سبّاك');
    // The same resident again, spelled another way: one person looking for a plumber.
    searchEverything('السباك');
    // Someone else.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->getJson('/api/v1/search?'.http_build_query(['q' => 'سباك']))->assertOk();
    // The trade نجار exists, but no carpenter does: that is a search that found nothing.
    searchEverything('نجار');

    expect(SearchedTerm::query()->orderBy('term')->get()->map(fn (SearchedTerm $term): array => [$term->term, $term->area->value, $term->count, $term->results_count])->all())
        ->toBe([['سباك', 'all', 2, 2], ['نجار', 'all', 1, 0]]);
});

it('stays within a few queries, whatever is found', function (): void {
    Provider::factory()->count(6)->published()->withTrade($this->plumbing)->create();
    Property::factory()->count(6)->published()->create(['title' => 'شقة جنب السباك', 'description' => 'وصف']);
    searchEverything('سباك');

    DB::enableQueryLog();
    searchEverything('سباك');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Four searches (each in its own short transaction), the rows and their relations, the count.
    expect($queries)->toBeLessThanOrEqual(40);
});
