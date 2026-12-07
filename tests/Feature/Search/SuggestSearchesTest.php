<?php

declare(strict_types=1);

use App\Domains\Geography\Models\City;
use App\Domains\Geography\Models\District;
use App\Domains\Places\Models\PlaceCategory;
use App\Domains\Search\Actions\SuggestSearches;
use App\Domains\Search\Enums\SearchArea;
use App\Domains\Search\Models\SearchedTerm;
use App\Domains\Services\Models\Trade;
use App\Support\Search\SearchVocabulary;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->district = District::factory()->for(City::factory())->create(['name_ar' => 'الحي السابع', 'name_en' => 'Seventh District']);
    $this->plumbing = Trade::factory()->create(['name_ar' => 'سباك', 'name_en' => 'Plumber', 'sort_order' => 1]);
    $this->carpentry = Trade::factory()->create(['name_ar' => 'نجار', 'name_en' => 'Carpenter', 'sort_order' => 2]);
    $this->supermarkets = PlaceCategory::factory()->create(['name_ar' => 'سوبر ماركت', 'name_en' => 'Supermarkets', 'sort_order' => 1]);
    $this->sweets = PlaceCategory::factory()->create(['name_ar' => 'حلويات', 'name_en' => 'Sweets', 'parent_id' => $this->supermarkets->id]);
    // Words some content holds: a term is offered only when all its words are such words.
    new SearchVocabulary()->remember('سباك شاطر ممتاز اسمه فلان سباكه غاز قديم جديد رقم 1 2 3 4 5 6 7 8 9 10 11 12');
});

/**
 * @return list<array{type: string, id: string|null, text: string}>
 */
function suggestions(string $q, string $locale = 'ar'): array
{
    return test()->getJson('/api/v1/search/suggest?'.http_build_query(['q' => $q]), ['Accept-Language' => $locale])->assertOk()->json('data');
}

it('suggests trades, categories and districts from two letters on', function (): void {
    expect(suggestions('سب'))->toBe([['type' => 'trade', 'id' => $this->plumbing->id, 'text' => 'سباك']])
        ->and(suggestions('سبا'))->toBe([['type' => 'trade', 'id' => $this->plumbing->id, 'text' => 'سباك']])
        // سو begins the category; سباك does not begin with it.
        ->and(suggestions('سو'))->toBe([['type' => 'place_category', 'id' => $this->supermarkets->id, 'text' => 'سوبر ماركت']])
        ->and(suggestions('حلو'))->toBe([['type' => 'place_category', 'id' => $this->sweets->id, 'text' => 'حلويات']])
        ->and(suggestions('السابع'))->toBe([['type' => 'district', 'id' => $this->district->id, 'text' => 'الحي السابع']])
        ->and(suggestions('حي'))->toBe([['type' => 'district', 'id' => $this->district->id, 'text' => 'الحي السابع']])
        ->and(suggestions('زز'))->toBe([]);
});

it('answers in the language asked for, and matches English names', function (): void {
    expect(suggestions('plu', 'en'))->toBe([['type' => 'trade', 'id' => $this->plumbing->id, 'text' => 'Plumber']])
        ->and(suggestions('plu'))->toBe([['type' => 'trade', 'id' => $this->plumbing->id, 'text' => 'سباك']])
        ->and(suggestions('سب', 'en'))->toBe([['type' => 'trade', 'id' => $this->plumbing->id, 'text' => 'Plumber']]);
});

it('forgives spelling as search does', function (string $typed): void {
    expect(array_column(suggestions($typed), 'text'))->toContain('سباك');
})->with(['سبّاك', 'سباكة', 'السباك', 'سبااك']);

it('asks every word typed to match', function (): void {
    expect(suggestions('سوبر ما'))->toBe([['type' => 'place_category', 'id' => $this->supermarkets->id, 'text' => 'سوبر ماركت']])
        ->and(suggestions('سوبر زز'))->toBe([]);
});

it('adds terms people search often, once they were searched enough and found something', function (): void {
    Date::setTestNow('2026-12-07 12:00:00');
    SearchedTerm::factory()->create(['term' => 'سباك شاطر', 'count' => 2, 'searched_on' => '2026-12-06', 'area' => SearchArea::All]);
    SearchedTerm::factory()->create(['term' => 'سباك شاطر', 'count' => 1, 'searched_on' => '2026-12-07', 'area' => SearchArea::Providers]);
    // Searched twice only: one person's search is not shown to everyone.
    SearchedTerm::factory()->create(['term' => 'سباك اسمه فلان', 'count' => 2, 'searched_on' => '2026-12-07']);
    // Found nothing: suggesting it would send people nowhere.
    SearchedTerm::factory()->create(['term' => 'سباكه غاز', 'count' => 9, 'results_count' => 0, 'searched_on' => '2026-12-07']);
    // Too long ago.
    SearchedTerm::factory()->create(['term' => 'سباك قديم', 'count' => 9, 'searched_on' => '2026-11-01']);
    SearchedTerm::factory()->create(['term' => 'سباك ممتاز', 'count' => 5, 'searched_on' => '2026-12-05']);
    // The trade's own name, searched most of all: offered once, as the trade.
    SearchedTerm::factory()->create(['term' => 'سباك', 'count' => 90, 'searched_on' => '2026-12-07']);

    expect(suggestions('سباك'))->toBe([
        ['type' => 'trade', 'id' => $this->plumbing->id, 'text' => 'سباك'],
        ['type' => 'term', 'id' => null, 'text' => 'سباك ممتاز'],
        ['type' => 'term', 'id' => null, 'text' => 'سباك شاطر'],
    ]);
});

it('never offers a term with a word no content holds: nobody can write a line of their own into the suggestions', function (): void {
    // Any term with one word that matches finds something, so "found something" does not vouch
    // for the other words, and one person counts again every day.
    SearchedTerm::factory()->create(['term' => 'سباك حرامي', 'count' => 50, 'results_count' => 12]);
    SearchedTerm::factory()->create(['term' => 'سباك شاطر', 'count' => 5, 'results_count' => 12]);

    expect(array_column(suggestions('سباك'), 'text'))->toBe(['سباك', 'سباك شاطر']);

    // Once content holds the word, the term describes something residents can find.
    new SearchVocabulary()->remember('حرامي');
    $this->travel(16)->minutes();

    expect(array_column(suggestions('سباك'), 'text'))->toBe(['سباك', 'سباك حرامي', 'سباك شاطر']);
});

it('answers from the cache: no query once it is warm, and a renamed trade is seen at once', function (): void {
    SearchedTerm::factory()->create(['term' => 'سباك شاطر', 'count' => 5]);
    suggestions('سب');

    DB::enableQueryLog();
    $warm = suggestions('سبا');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queries)->toBe([])
        ->and($warm)->toHaveCount(2);

    // The names follow the options' cache, which goes when an admin saves a trade.
    $this->plumbing->update(['name_ar' => 'سباكة وصحي']);
    Trade::factory()->create(['name_ar' => 'سباك غاز', 'name_en' => 'Gas fitter', 'sort_order' => 3]);

    expect(array_column(suggestions('سبا'), 'text'))->toBe(['سباكة وصحي', 'سباك غاز', 'سباك شاطر']);

    // The terms are kept for a quarter of an hour.
    SearchedTerm::factory()->create(['term' => 'سباك جديد', 'count' => 9]);
    expect(array_column(suggestions('سبا'), 'text'))->not->toContain('سباك جديد');

    $this->travel(16)->minutes();
    expect(array_column(suggestions('سبا'), 'text'))->toContain('سباك جديد');
});

it('offers eight lines at most', function (): void {
    foreach (range(1, 12) as $number) {
        SearchedTerm::factory()->create(['term' => "سباك رقم {$number}", 'count' => 20 - $number]);
    }

    $lines = suggestions('سباك');

    expect($lines)->toHaveCount(8)
        ->and($lines[0]['type'])->toBe('trade')
        ->and($lines[1]['text'])->toBe('سباك رقم 1');
});

it('needs two letters', function (string $q): void {
    $this->getJson('/api/v1/search/suggest?'.http_build_query(['q' => $q]))->assertUnprocessable()->assertJsonValidationErrors('q');
})->with(['', 'س', str_repeat('س', 101)]);

it('answers nothing for characters that are not letters', function (): void {
    expect(suggestions('؟!'))->toBe([])
        ->and(suggestions('س ؟'))->toBe([]);
});

it('has its own budget, apart from the rest of the API', function (): void {
    config(['awez.rate_limits.suggest.per_ip_per_minute' => 3, 'awez.rate_limits.api.per_ip_per_minute' => 2]);

    foreach (range(1, 3) as $call) {
        $this->getJson('/api/v1/search/suggest?q=plu')->assertOk();
    }

    $this->getJson('/api/v1/search/suggest?q=plu')->assertTooManyRequests()->assertJsonPath('code', 'too_many_requests');

    // The rest of the API still answers: typing did not use its budget.
    $this->getJson('/api/v1/services/options')->assertOk();
});

it('keeps the cache key the action names', function (): void {
    suggestions('سب');

    expect(Cache::has(SuggestSearches::TERMS_CACHE_KEY))->toBeTrue();
});
