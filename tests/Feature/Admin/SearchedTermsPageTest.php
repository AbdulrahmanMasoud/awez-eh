<?php

declare(strict_types=1);

use App\Domains\Identity\Enums\AdminRole;
use App\Domains\Identity\Support\AdminPermissions;
use App\Domains\Search\Enums\SearchArea;
use App\Domains\Search\Models\SearchedTerm;
use App\Filament\Pages\SearchedTerms;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    // A Monday; the week began on Saturday 2026-12-05.
    Date::setTestNow('2026-12-07 12:00:00');
});

it('opens for super admins and data entry only', function (AdminRole $role, int $status): void {
    actingAsAdmin($role);

    $this->get(SearchedTerms::getUrl())->assertStatus($status);
})->with([
    [AdminRole::SuperAdmin, 200],
    [AdminRole::DataEntry, 200],
    [AdminRole::Moderator, 403],
    [AdminRole::Sales, 403],
]);

it('gives the permission to super admins and data entry by default', function (): void {
    expect(AdminPermissions::all())->toContain('View:SearchedTerms')
        ->and(AdminPermissions::defaultsFor(AdminRole::SuperAdmin))->toContain('View:SearchedTerms')
        ->and(AdminPermissions::defaultsFor(AdminRole::DataEntry))->toContain('View:SearchedTerms')
        ->and(AdminPermissions::defaultsFor(AdminRole::Moderator))->not->toContain('View:SearchedTerms')
        ->and(AdminPermissions::defaultsFor(AdminRole::Sales))->not->toContain('View:SearchedTerms');
});

it('lists the week\'s terms: those that found nothing first, then the most searched', function (): void {
    actingAsAdmin(AdminRole::DataEntry);

    // سباك: 3 + 4 searches this week, found something each time.
    SearchedTerm::factory()->create(['term' => 'سباك', 'count' => 3, 'results_count' => 5, 'searched_on' => '2026-12-05']);
    SearchedTerm::factory()->create(['term' => 'سباك', 'count' => 4, 'results_count' => 6, 'searched_on' => '2026-12-07']);
    // نجار: found nothing.
    SearchedTerm::factory()->create(['term' => 'نجار', 'count' => 2, 'results_count' => 0, 'searched_on' => '2026-12-06']);
    // دكتور اسنان: found nothing, searched more.
    SearchedTerm::factory()->create(['term' => 'دكتور اسنان', 'count' => 6, 'results_count' => 0, 'searched_on' => '2026-12-06']);
    // بيتزا: found nothing on Saturday, something on Monday: it is not missing any more.
    SearchedTerm::factory()->create(['term' => 'بيتزا', 'count' => 1, 'results_count' => 0, 'searched_on' => '2026-12-05', 'area' => SearchArea::Places]);
    SearchedTerm::factory()->create(['term' => 'بيتزا', 'count' => 9, 'results_count' => 2, 'searched_on' => '2026-12-07', 'area' => SearchArea::Places]);
    // Last week's.
    SearchedTerm::factory()->create(['term' => 'ثلاجه', 'count' => 50, 'results_count' => 0, 'searched_on' => '2026-12-04']);

    $page = Livewire::test(SearchedTerms::class)->assertOk();

    $rows = $page->instance()->getTableRecords()->map(fn (SearchedTerm $row): array => [$row->term, $row->area->value, (int) $row->getAttribute('searches'), (int) $row->getAttribute('last_results')])->values()->all();

    expect($rows)->toBe([
        ['دكتور اسنان', 'all', 6, 0],
        ['نجار', 'all', 2, 0],
        ['بيتزا', 'places', 10, 2],
        ['سباك', 'all', 7, 6],
    ]);

    $page->assertSee('اللي الناس دورت عليه')
        ->assertSee('مفيش نتايج')
        ->assertSee('البحث العام')
        ->assertSee('الأماكن')
        ->assertDontSee('ثلاجه');
});

it('filters by week, by area and by whether anything was found', function (): void {
    actingAsAdmin();
    SearchedTerm::factory()->create(['term' => 'سباك', 'count' => 3, 'results_count' => 5, 'searched_on' => '2026-12-06']);
    SearchedTerm::factory()->create(['term' => 'نجار', 'count' => 2, 'results_count' => 0, 'searched_on' => '2026-12-06', 'area' => SearchArea::Providers]);
    SearchedTerm::factory()->create(['term' => 'ثلاجه', 'count' => 50, 'results_count' => 0, 'searched_on' => '2026-12-04', 'area' => SearchArea::UsedItems]);

    $terms = fn ($page): array => $page->instance()->getTableRecords()->pluck('term')->all();

    expect($terms(Livewire::test(SearchedTerms::class)))->toBe(['نجار', 'سباك'])
        ->and($terms(Livewire::test(SearchedTerms::class)->filterTable('week', '2026-11-28')))->toBe(['ثلاجه'])
        ->and($terms(Livewire::test(SearchedTerms::class)->filterTable('area', 'providers')))->toBe(['نجار'])
        ->and($terms(Livewire::test(SearchedTerms::class)->filterTable('found', 'nothing')))->toBe(['نجار'])
        ->and($terms(Livewire::test(SearchedTerms::class)->filterTable('found', 'something')))->toBe(['سباك']);
});

it('pages through many terms without a key of their own', function (): void {
    actingAsAdmin();

    foreach (range(1, 30) as $number) {
        SearchedTerm::factory()->create(['term' => "كلمه {$number}", 'count' => $number, 'searched_on' => '2026-12-06']);
    }

    $page = Livewire::test(SearchedTerms::class)->assertOk();

    expect($page->instance()->getTableRecords()->total())->toBe(30)
        ->and($page->instance()->getTableRecords()->first()?->term)->toBe('كلمه 30');
});

it('shows nothing of who searched: the page reads counts only', function (): void {
    actingAsAdmin();
    SearchedTerm::factory()->create(['term' => 'سباك', 'searched_on' => '2026-12-06']);

    $columns = array_keys(Livewire::test(SearchedTerms::class)->instance()->getTable()->getColumns());

    expect($columns)->toBe(['term', 'area', 'searches', 'last_results', 'last_searched_on']);
});
