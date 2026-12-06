<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Identity\Models\User;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Moderation\Enums\ContentStatus;
use App\Domains\Places\Models\Place;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Places\Models\PlaceItem;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Search\Actions\RefillSearchText;
use App\Domains\Search\Support\SearchableModels;
use App\Domains\Services\Actions\SetProviderTrades;
use App\Domains\Services\Models\Provider;
use App\Domains\Services\Models\Trade;
use App\Support\Search\SearchableText;
use App\Support\Text\HasSearchText;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->district = District::factory()->for(City::factory())->create();
});

it('searches a craftsman by the names of their trades, in both languages', function (): void {
    $plumber = Trade::factory()->create(['name_ar' => 'سباك', 'name_en' => 'Plumber']);
    $electrician = Trade::factory()->create(['name_ar' => 'كهربائي', 'name_en' => 'Electrician']);
    Sanctum::actingAs(User::factory()->withPhone()->create());

    $id = $this->postJson('/api/v1/me/provider', [
        'display_name' => 'الأسطى محمود',
        'bio' => 'شغل نضيف',
        'trade_ids' => [$plumber->id],
        'primary_trade_id' => $plumber->id,
        'prices' => [],
        'district_id' => $this->district->id,
        'lat' => 30.37,
        'lng' => 30.50,
        'service_radius_km' => 10,
        'years_experience' => 5,
    ])->assertCreated()->json('data.id');

    $provider = Provider::query()->findOrFail($id);
    expect($provider->search_text)->toBe('الاسطي اسطي محمود شغل نضيف سباك plumber');

    // Changing the trades changes the text, and nothing else of the row.
    $updatedAt = $provider->updated_at;
    $this->travel(5)->minutes();
    app(SetProviderTrades::class)->handle($provider, [$electrician->id], $electrician->id);

    $provider->refresh();
    expect($provider->search_text)->toBe('الاسطي اسطي محمود شغل نضيف كهربايي electrician')
        ->and($provider->updated_at->equalTo($updatedAt))->toBeTrue();

    // The name and the bio change: the trades stay in the text.
    $provider->update(['bio' => 'خبرة طويلة']);
    expect($provider->refresh()->search_text)->toBe('الاسطي اسطي محمود خبره طويله كهربايي electrician');
});

it('follows a trade an admin renames', function (): void {
    $trade = Trade::factory()->create(['name_ar' => 'سباك', 'name_en' => 'Plumber']);
    $with = Provider::factory()->published()->withTrade($trade)->create(['display_name' => 'محمود', 'bio' => null]);
    $without = Provider::factory()->published()->withTrade()->create(['display_name' => 'حسن', 'bio' => null]);
    $otherText = $without->refresh()->search_text;

    $trade->update(['name_ar' => 'سباكة وصحي']);

    expect($with->refresh()->search_text)->toBe('محمود سباكه وصحي plumber')
        ->and($without->refresh()->search_text)->toBe($otherText);

    // A change that is not of the name reads no craftsman.
    DB::enableQueryLog();
    $trade->update(['sort_order' => 9]);
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, '"providers"'))->all())->toBe([]);
});

it('searches a place by its category, the category above it, and its items', function (): void {
    $restaurants = PlaceCategory::factory()->create(['name_ar' => 'مطاعم', 'name_en' => 'Restaurants']);
    $grills = PlaceCategory::factory()->create(['name_ar' => 'مشويات', 'name_en' => 'Grills', 'parent_id' => $restaurants->id]);
    $pharmacies = PlaceCategory::factory()->create(['name_ar' => 'صيدليات', 'name_en' => 'Pharmacies']);
    $place = Place::factory()->published()->create(['name' => 'أبو علي', 'description' => null, 'place_category_id' => $grills->id]);

    expect($place->refresh()->search_text)->toBe('ابو علي')
        ->and($place->syncSearchText())->toBeTrue()
        ->and($place->search_text)->toBe('ابو علي مشويات grills مطاعم restaurants');

    $item = PlaceItem::factory()->for($place)->create(['name' => 'كفتة مشوية', 'sort_order' => 1]);
    PlaceItem::factory()->for($place)->create(['name' => 'بيتزا مارجريتا', 'sort_order' => 2]);
    expect($place->refresh()->search_text)->toBe('ابو علي مشويات grills مطاعم restaurants كفته مشويه بيتزا مارجريتا');

    $item->update(['name' => 'ريش ضاني']);
    expect($place->refresh()->search_text)->toContain('ريش ضاني')->not->toContain('كفته');

    // A change of an item that is not its name leaves the place alone.
    DB::enableQueryLog();
    $item->update(['is_available' => false]);
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'update "places"'))->all())->toBe([]);
    DB::disableQueryLog();

    $item->delete();
    expect($place->refresh()->search_text)->not->toContain('ريش');

    // The category changes: its names follow.
    $place->update(['place_category_id' => $pharmacies->id]);
    expect($place->refresh()->search_text)->toBe('ابو علي صيدليات pharmacies بيتزا مارجريتا');
});

it('follows items added, renamed and removed through the API, without a review', function (): void {
    $owner = User::factory()->withPhone()->create();
    $place = Place::factory()->for($owner)->published()->create(['name' => 'فطاطري السلطان', 'description' => null]);
    Sanctum::actingAs($owner);

    $id = $this->postJson("/api/v1/places/{$place->id}/items", ['name' => 'بيتزا سي فود'])->assertCreated()->json('data.id');
    expect($place->refresh()->search_text)->toContain('بيتزا')
        ->and($place->status)->toBe(ContentStatus::Published)
        ->and($place->changed_since_review)->toBeFalse()
        ->and(Place::search('بيتزا')->keys()->all())->toBe([$place->id]);

    $this->patchJson("/api/v1/places/{$place->id}/items/{$id}", ['name' => 'فطيرة مشكلة'])->assertOk();
    expect(Place::search('بيتزا')->keys()->all())->toBe([])
        ->and(Place::search('فطيره')->keys()->all())->toBe([$place->id]);

    $this->deleteJson("/api/v1/places/{$place->id}/items/{$id}")->assertNoContent();
    expect(Place::search('فطيره مشكله')->keys()->all())->toBe([])
        ->and($place->refresh()->status)->toBe(ContentStatus::Published);
});

it('follows a category of places an admin renames, for its places and its subcategories\' places', function (): void {
    $restaurants = PlaceCategory::factory()->create(['name_ar' => 'مطاعم', 'name_en' => 'Restaurants']);
    $grills = PlaceCategory::factory()->create(['name_ar' => 'مشويات', 'name_en' => 'Grills', 'parent_id' => $restaurants->id]);
    $direct = Place::factory()->published()->create(['name' => 'كشري التحرير', 'description' => null, 'place_category_id' => $restaurants->id]);
    $child = Place::factory()->published()->create(['name' => 'حاتي الريف', 'description' => null, 'place_category_id' => $grills->id]);
    $other = Place::factory()->published()->create(['name' => 'صيدلية', 'description' => null]);
    $otherText = $other->refresh()->search_text;

    $restaurants->update(['name_ar' => 'مطاعم وكافيهات']);

    expect($direct->refresh()->search_text)->toBe('كشري التحرير تحرير مطاعم وكافيهات restaurants')
        ->and($child->refresh()->search_text)->toBe('حاتي الريف ريف مشويات grills مطاعم وكافيهات restaurants')
        ->and($other->refresh()->search_text)->toBe($otherText);
});

it('keeps the search text out of what an edit is reviewed for', function (): void {
    $owner = User::factory()->withPhone()->create();
    $place = Place::factory()->for($owner)->published()->create(['delivers' => false]);
    Sanctum::actingAs($owner);

    // Delivery alone keeps a published place public, though the text is recomputed with the category.
    $this->patchJson("/api/v1/places/{$place->id}", ['delivers' => true])->assertOk()->assertJsonPath('data.status', 'published');
});

it('refills every searchable row by the current rule, and changes nothing the second time', function (): void {
    Date::setTestNow('2026-12-07 10:00:00');
    $trade = Trade::factory()->create(['name_ar' => 'سباك', 'name_en' => 'Plumber']);
    $property = Property::factory()->published()->create(['title' => 'شقة في الحي الثاني', 'description' => 'قريبة من الجامعة']);
    $provider = Provider::factory()->published()->create(['display_name' => 'محمود', 'bio' => null]);
    $provider->trades()->attach($trade, ['is_primary' => true]);
    $item = UsedItem::factory()->published()->create(['title' => 'غسّالة، توشيبا', 'description' => 'حالة ممتازة']);

    // As rows written before step 2.6: short words and punctuation in, trades out.
    DB::table('properties')->where('id', $property->id)->update(['search_text' => 'شقه في الحي الثاني قريبه من الجامعه']);
    DB::table('used_items')->where('id', $item->id)->update(['search_text' => 'غساله، توشيبا حاله ممتازه']);
    DB::table('providers')->where('id', $provider->id)->update(['search_text' => 'محمود']);

    Date::setTestNow('2026-12-08 10:00:00');
    $first = app(RefillSearchText::class)->handle();

    expect($first[Property::class])->toBe(['rows' => 1, 'changed' => 1])
        ->and($first[Provider::class])->toBe(['rows' => 1, 'changed' => 1])
        ->and($first[UsedItem::class])->toBe(['rows' => 1, 'changed' => 1])
        ->and(array_keys($first))->toBe(SearchableModels::ALL)
        ->and($property->refresh()->search_text)->toBe('شقه الحي الثاني ثاني قريبه الجامعه جامعه')
        ->and($provider->refresh()->search_text)->toBe('محمود سباك plumber')
        ->and($item->refresh()->search_text)->toBe('غساله توشيبا حاله ممتازه')
        // The text follows; the row's own date does not move.
        ->and($property->updated_at->toDateString())->toBe('2026-12-07');

    $second = app(RefillSearchText::class)->handle();

    expect(array_sum(array_column($second, 'changed')))->toBe(0)
        ->and(array_sum(array_column($second, 'rows')))->toBe(3);
});

it('refills from the command line', function (): void {
    $property = Property::factory()->published()->create(['title' => 'شقة', 'description' => 'وصف']);
    DB::table('properties')->where('id', $property->id)->update(['search_text' => 'قديم']);

    $this->artisan('awez:refill-search-text')->assertSuccessful()->expectsOutputToContain('1 rows, 1 changed');

    expect($property->refresh()->search_text)->toBe('شقه وصف');
});

it('lists every model that keeps a search text residents search', function (): void {
    $searchable = array_values(array_filter(modelClasses(), fn (string $model): bool => in_array(SearchableText::class, class_uses_recursive($model), true)));
    $expected = SearchableModels::ALL;
    sort($expected);

    expect($searchable)->toBe($expected);

    // Every one of them keeps its text by the one rule.
    foreach ($searchable as $model) {
        expect(class_uses_recursive($model))->toContain(HasSearchText::class);
    }
});
