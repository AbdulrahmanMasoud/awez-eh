<?php

declare(strict_types=1);

namespace App\Domains\Search\Actions;

use App\Domains\Search\Enums\SearchArea;
use App\Domains\Search\Models\SearchedTerm;
use App\Support\Search\SearchTerm;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Counts a search: the normalized term, where it was searched, the day, and how many results it
 * found. One row per term, area and day, counted up. Nothing of who searched is kept: no
 * account, no IP address. A term that holds seven digits or more is not kept at all: it may be
 * a phone number or an ID someone typed.
 */
final readonly class RecordSearch
{
    /** From this many digits on, a term may be a phone number. */
    private const int DIGITS_OF_A_NUMBER = 7;

    public function handle(SearchArea $area, SearchTerm $term, int $resultsCount): void
    {
        if ($term->isEmpty() || $this->mayBePersonal($term)) {
            return;
        }

        $now = Date::now();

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
            ['results_count', 'updated_at', 'count' => DB::raw('search_terms.count + 1')],
        ));
    }

    private function mayBePersonal(SearchTerm $term): bool
    {
        return preg_match_all('/\d/', $term->text()) >= self::DIGITS_OF_A_NUMBER;
    }
}
