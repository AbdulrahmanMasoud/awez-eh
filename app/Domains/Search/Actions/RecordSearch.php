<?php

declare(strict_types=1);

namespace App\Domains\Search\Actions;

use App\Domains\Search\Enums\SearchArea;
use App\Domains\Search\Models\SearchedTerm;
use App\Support\Search\SearchTerm;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Counts a search: the normalized term, where it was searched, the day, and how many results it
 * found. One row per term, area and day, counted up once a day (UTC) per searcher, an account or
 * a guest's IP address, so the count says how many people looked for it, not how often one of
 * them tried. Nothing of who searched is kept: the row has no account and no IP address, and the
 * searcher only names a cache key for a day, hashed with the term and the app's key. A term that holds seven digits or more in a row, spaced or not, is not
 * kept at all: it may be a phone number or an ID someone typed.
 */
final readonly class RecordSearch
{
    private const int DAY_IN_SECONDS = 86_400;

    /** Seven digits or more, with at most a space between them: long enough for a phone number. */
    private const string MAY_BE_A_NUMBER = '/\d(?: ?\d){6,}/';

    /**
     * @param  string|null  $searcher  Who searches (`user:<id>` or `ip:<address>`); null counts every call.
     */
    public function handle(SearchArea $area, SearchTerm $term, int $resultsCount, ?string $searcher = null): void
    {
        if ($term->isEmpty() || $this->mayBePersonal($term)) {
            return;
        }

        $now = Date::now();
        $counts = $searcher === null || $this->firstToday($area, $term, $searcher, $now->toDateString());

        // A search must answer even if counting it fails.
        rescue(fn (): int => SearchedTerm::query()->upsert(
            [[
                'id' => (string) Str::uuid7(),
                'term' => $term->text(),
                'area' => $area->value,
                'results_count' => $resultsCount,
                'searched_on' => $now->toDateString(),
                'count' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['searched_on', 'area', 'term'],
            ['results_count', 'updated_at', 'count' => DB::raw('search_terms.count + '.($counts ? 1 : 0))],
        ));
    }

    /**
     * Whether this searcher had not yet searched the term in the area today. add() writes only
     * if the key is missing, atomically. The key is a hash: it shows neither who nor what.
     */
    private function firstToday(SearchArea $area, SearchTerm $term, string $searcher, string $day): bool
    {
        $key = hash_hmac('sha256', implode('|', [$area->value, $term->text(), $searcher, $day]), Config::string('app.key'));

        return Cache::add("searched:{$key}", true, self::DAY_IN_SECONDS);
    }

    private function mayBePersonal(SearchTerm $term): bool
    {
        return preg_match(self::MAY_BE_A_NUMBER, $term->text()) === 1;
    }
}
