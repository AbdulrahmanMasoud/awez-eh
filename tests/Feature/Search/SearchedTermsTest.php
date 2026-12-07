<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Search\Actions\RecordSearch;
use App\Domains\Search\Enums\SearchArea;
use App\Domains\Search\Jobs\PruneSearchedTerms;
use App\Domains\Search\Models\SearchedTerm;
use App\Support\Search\SearchTerm;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

/**
 * @return list<array{string, string, int, int, string}>
 */
function recordedTerms(): array
{
    return SearchedTerm::query()->orderBy('searched_on')->orderBy('area')->orderBy('term')->get()
        ->map(fn (SearchedTerm $term): array => [$term->term, $term->area->value, $term->count, $term->results_count, $term->searched_on->toDateString()])
        ->all();
}

it('counts a term once per area and day, with what the last search found', function (): void {
    $record = app(RecordSearch::class);
    Date::setTestNow('2026-12-07 23:30:00');

    $record->handle(SearchArea::All, SearchTerm::from('شقّة للإيجار'), 4);
    $record->handle(SearchArea::All, SearchTerm::from('الشقة إيجار'), 6);
    $record->handle(SearchArea::Properties, SearchTerm::from('شقة ايجار'), 6);
    $record->handle(SearchArea::All, SearchTerm::from('سباك'), 0);

    // The day is UTC's (invariant 4): half past one at night in Cairo is still the 7th.
    Date::setTestNow('2026-12-08 00:10:00');
    $record->handle(SearchArea::All, SearchTerm::from('شقة ايجار'), 5);

    expect(recordedTerms())->toBe([
        ['سباك', 'all', 1, 0, '2026-12-07'],
        ['شقه ايجار', 'all', 2, 6, '2026-12-07'],
        ['شقه ايجار', 'properties', 1, 6, '2026-12-07'],
        ['شقه ايجار', 'all', 1, 5, '2026-12-08'],
    ]);
});

it('counts a term once a day for each searcher, an account or a guest\'s address', function (): void {
    Date::setTestNow('2026-12-07 10:00:00');
    Property::factory()->published()->create(['title' => 'شقة للإيجار', 'description' => 'وصف']);
    $search = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->getJson('/api/v1/search?'.http_build_query(['q' => 'شقة']))->assertOk();

    // A guest searching three times is one search; another address is another.
    $search('203.0.113.1');
    $search('203.0.113.1');
    $search('203.0.113.1');
    $search('203.0.113.2');
    expect(recordedTerms())->toBe([['شقه', 'all', 2, 1, '2026-12-07']]);

    // An account counts by itself, whatever address it comes from.
    Sanctum::actingAs(User::factory()->create());
    $search('203.0.113.1');
    $search('203.0.113.50');
    expect(recordedTerms())->toBe([['شقه', 'all', 3, 1, '2026-12-07']]);

    // The list's own area is counted apart, and the next day counts again.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])->getJson('/api/v1/properties?'.http_build_query(['q' => 'شقة']))->assertOk();
    Date::setTestNow('2026-12-08 10:00:00');
    $search('203.0.113.1');

    expect(recordedTerms())->toBe([
        ['شقه', 'all', 3, 1, '2026-12-07'],
        ['شقه', 'properties', 1, 1, '2026-12-07'],
        ['شقه', 'all', 1, 1, '2026-12-08'],
    ]);
});

it('keeps the searcher out of the cache too: the key shows neither who nor what', function (): void {
    $store = Cache::getStore();
    $resident = User::factory()->create();
    Sanctum::actingAs($resident);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->getJson('/api/v1/search?'.http_build_query(['q' => 'شقة']))->assertOk();

    $keys = array_keys((fn (): array => $this->storage)->call($store));
    $searched = array_values(array_filter($keys, fn (string $key): bool => str_contains($key, 'searched:')));

    expect($searched)->toHaveCount(1)
        ->and($searched[0])->toMatch('/searched:[0-9a-f]{64}$/')
        ->and(implode(' ', $keys))->not->toContain($resident->id)
        ->and(implode(' ', $keys))->not->toContain('203.0.113.77');
});

it('holds nothing that says who searched', function (): void {
    expect(Schema::getColumnListing('search_terms'))->toBe(['id', 'term', 'area', 'results_count', 'searched_on', 'count', 'created_at', 'updated_at']);

    $resident = User::factory()->withPhone('01098765432')->create(['email' => 'searcher@example.com']);
    Sanctum::actingAs($resident);
    Property::factory()->published()->create(['title' => 'شقة للإيجار', 'description' => 'وصف']);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->getJson('/api/v1/search?'.http_build_query(['q' => 'شقة']))->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->getJson('/api/v1/properties?'.http_build_query(['q' => 'شقة']))->assertOk();

    $stored = json_encode(DB::table('search_terms')->get()->all(), JSON_UNESCAPED_UNICODE);

    expect(DB::table('search_terms')->count())->toBe(2)
        ->and($stored)->not->toContain($resident->id)
        ->and($stored)->not->toContain('203.0.113.77')
        ->and($stored)->not->toContain('searcher@example.com')
        ->and($stored)->not->toContain('1098765432');
});

it('does not keep a term that may be a phone number or an ID', function (string $typed): void {
    app(RecordSearch::class)->handle(SearchArea::All, SearchTerm::from($typed), 0);
    $this->getJson('/api/v1/search?'.http_build_query(['q' => $typed]))->assertOk();

    expect(SearchedTerm::query()->count())->toBe(0);
})->with([
    'a mobile number' => '01098765432',
    'with a name' => 'محمود 01098765432',
    'in eastern digits' => '٠١٠٩٨٧٦٥٤٣٢',
    'spaced' => '010 9876 5432',
    'a national ID' => '29901011234567',
    'a landline in two groups' => 'شقة 482 6012',
]);

it('keeps a term with a few digits, as a model or a size has', function (): void {
    app(RecordSearch::class)->handle(SearchArea::UsedItems, SearchTerm::from('ايفون 128 جيجا 2023'), 2);

    expect(recordedTerms())->toHaveCount(1);
});

it('counts a list\'s search once, on its first page only, in the list\'s own area', function (): void {
    Property::factory()->count(25)->published()->create(['title' => 'شقة للبيع', 'description' => 'وصف']);

    $first = $this->getJson('/api/v1/properties?'.http_build_query(['q' => 'شقة']))->assertOk();
    $this->getJson('/api/v1/properties?'.http_build_query(['q' => 'شقة', 'cursor' => $first->json('meta.next_cursor')]))->assertOk()->assertJsonCount(5, 'data');
    $this->getJson('/api/v1/used-items?'.http_build_query(['q' => 'شقة']))->assertOk();
    $this->getJson('/api/v1/providers?'.http_build_query(['q' => 'شقة']))->assertOk();
    $this->getJson('/api/v1/places?'.http_build_query(['q' => 'شقة']))->assertOk();
    // A list without q counts nothing.
    $this->getJson('/api/v1/properties')->assertOk();

    expect(SearchedTerm::query()->orderBy('area')->get()->map(fn (SearchedTerm $term): array => [$term->area->value, $term->count, $term->results_count])->all())
        ->toBe([['places', 1, 0], ['properties', 1, 25], ['providers', 1, 0], ['used_items', 1, 0]]);
});

it('answers the search even when counting it fails', function (): void {
    Property::factory()->published()->create(['title' => 'شقة للبيع', 'description' => 'وصف']);
    Schema::drop('search_terms');

    $this->getJson('/api/v1/search?'.http_build_query(['q' => 'شقة']))->assertOk()->assertJsonPath('data.properties.total', 1);
});

it('deletes what is older than 180 days, every day, and nothing twice', function (): void {
    Date::setTestNow('2026-12-07 03:45:00');
    $old = SearchedTerm::factory()->create(['searched_on' => '2026-06-09']);
    $edge = SearchedTerm::factory()->create(['searched_on' => '2026-06-10']);
    $recent = SearchedTerm::factory()->create(['searched_on' => '2026-12-06']);

    new PruneSearchedTerms()->handle();
    new PruneSearchedTerms()->handle();

    expect(SearchedTerm::query()->orderBy('searched_on')->pluck('id')->all())->toBe([$edge->id, $recent->id])
        ->and(SearchedTerm::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(config('awez.search.terms.keep_days'))->toBe(180);
});

it('runs the cleanup daily as a unique queued job', function (): void {
    $job = new PruneSearchedTerms;
    $event = collect(Schedule::events())->first(fn ($event): bool => str_contains((string) $event->description, 'PruneSearchedTerms'));

    expect($job)->toBeInstanceOf(ShouldQueue::class)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->backoff())->toBe([60, 300])
        ->and($event)->not->toBeNull()
        ->and($event->expression)->toBe('45 3 * * *');
});
