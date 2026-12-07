<?php

declare(strict_types=1);

use App\Domains\CityGuide\Models\GuideEntry;
use App\Domains\CityGuide\Models\NewsItem;
use App\Domains\Marketplace\Models\UsedItem;
use App\Domains\Places\Models\Place;
use App\Domains\RealEstate\Models\Property;
use App\Domains\Requests\Enums\RequestStatus;
use App\Domains\Requests\Models\ServiceRequest;
use App\Domains\Search\Support\SearchableModels;
use App\Domains\Services\Models\Provider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Many copies of a row with new ids and other words, written by the database: enough rows for
 * the planner to choose a plan as it would for a real table, where few rows match a term.
 */
function copyRow(Model $row, int $copies): void
{
    $table = $row->getTable();

    DB::statement("create temp table copies on commit drop as select original.* from {$table} original cross join generate_series(1, ?) where original.id = ?", [$copies, $row->getKey()]);
    DB::statement("update copies set id = uuidv7(), search_text = 'كلام مختلف تماما ' || md5(random()::text)");

    // One profile per account: each copy of a craftsman gets an account of its own.
    if ($row instanceof Provider) {
        DB::statement('update copies set user_id = uuidv7()');
        DB::statement('create temp table owners on commit drop as select copies.user_id as new_id, users.* from users cross join copies where users.id = ?', [$row->user_id]);
        DB::statement('update owners set id = new_id, email = null, phone = null, phone_verified_at = null');
        DB::statement('alter table owners drop column new_id');
        DB::statement('insert into users select * from owners');
        DB::statement('drop table owners');
    }

    DB::statement("insert into {$table} select * from copies");
    DB::statement('drop table copies');
    // New rows wait in the index's pending list until a vacuum files them; the planner prices
    // a search through that list as a scan, so they are filed now, as on a table at rest.
    DB::select("select gin_clean_pending_list('{$table}_search_text_trgm_index'::regclass)");
    DB::statement("analyze {$table}");
}

it('prices the trigram word operators at their real cost, as the owner decided', function (): void {
    $costs = DB::table('pg_proc')
        ->whereIn('proname', ['strict_word_similarity_op', 'strict_word_similarity_commutator_op'])
        ->orderBy('proname')
        ->pluck('procost', 'proname')
        ->map(fn (mixed $cost): int => (int) $cost)
        ->all();

    expect($costs)->toBe(['strict_word_similarity_commutator_op' => 100, 'strict_word_similarity_op' => 100]);
});

it('lists a row per searchable model below', function (): void {
    expect(SearchableModels::ALL)->toBe([Property::class, Provider::class, Place::class, UsedItem::class, ServiceRequest::class, GuideEntry::class, NewsItem::class]);
});

/**
 * The plan of the search a model's `search()` runs for a term, as PostgreSQL explains it.
 *
 * @param  class-string<Model>  $model
 */
function searchPlan(string $model, string $term): string
{
    $searches = [];
    DB::listen(function (QueryExecuted $query) use (&$searches): void {
        if (str_contains($query->sql, 'search_text ~') && ! str_starts_with($query->sql, 'explain')) {
            $searches[] = [$query->sql, $query->bindings];
        }
    });

    $hits = $model::search($term)->take(5)->raw();

    expect($hits['total'])->toBe(1)
        ->and($searches)->toHaveCount(1);

    return collect(DB::select("explain {$searches[0][0]}", $searches[0][1]))->pluck('QUERY PLAN')->implode("\n");
}

it('searches each searchable table through its GIN trigram index, by the planner\'s own choice', function (Closure $row): void {
    /** @var Model $model */
    $model = $row();
    $table = $model->getTable();
    // Fewer rows are read faster in one pass, and the planner knows it.
    copyRow($model, 4000);

    // No setting is changed: this is the plan the search itself runs with.
    expect(searchPlan($model::class, 'ايجار محل'))
        ->toContain("Bitmap Index Scan on {$table}_search_text_trgm_index")
        ->toContain('Index Cond: (search_text ~ ')
        ->not->toContain("Seq Scan on {$table}");
})->with([
    'properties' => [fn (): Property => Property::factory()->published()->create(['title' => 'محل للإيجار', 'description' => 'على شارع رئيسي'])],
    'providers' => [fn (): Provider => Provider::factory()->published()->create(['display_name' => 'محل للإيجار', 'bio' => null])],
    'places' => [fn (): Place => Place::factory()->published()->create(['name' => 'محل للإيجار', 'description' => null])],
    'used_items' => [fn (): UsedItem => UsedItem::factory()->published()->create(['title' => 'محل للإيجار', 'description' => 'وصف'])],
    'requests' => [fn (): ServiceRequest => ServiceRequest::factory()->create(['body' => 'محل للإيجار', 'status' => RequestStatus::Open, 'expires_at' => now()->addDays(3)])],
    'guide_entries' => [fn (): GuideEntry => GuideEntry::factory()->create(['title' => 'محل للإيجار', 'body' => null, 'is_published' => true])],
    'news_items' => [fn (): NewsItem => NewsItem::factory()->create(['title' => 'محل للإيجار', 'body' => 'خبر', 'is_published' => true, 'published_at' => now()])],
]);
