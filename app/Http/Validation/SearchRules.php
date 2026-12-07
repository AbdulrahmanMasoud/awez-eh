<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Domains\Identity\Models\User;
use App\Support\Search\ListSearch;
use App\Support\Search\SearchTerm;
use Illuminate\Http\Request;

/**
 * `q` in a public list's query, the same for every kind: what the resident typed. The sort
 * `relevance` needs it, and is the order when `q` comes without a sort.
 */
final class SearchRules
{
    public const string RELEVANCE = 'relevance';

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return ['q' => ['nullable', 'required_if:sort,'.self::RELEVANCE, 'string', 'max:'.SearchTerm::MAX_LENGTH]];
    }

    /**
     * The parameter in the API docs.
     *
     * @param  string  $what  The plural of what the list holds: "properties", "places", ...
     * @return array<string, array<string, mixed>>
     */
    public static function queryParameters(string $what): array
    {
        return [
            'q' => [
                'description' => "What the resident typed: only {$what} that match it, with every other filter. Spelling is forgiven (`شقه` finds `شقة`, a typo still finds). Words under three letters are left out; when nothing is left the list is empty and `meta.search.hint` says why.",
                'example' => null,
            ],
        ];
    }

    /** The search of the list, when the query has one. */
    public static function search(Request $request): ?ListSearch
    {
        return $request->filled('q')
            ? new ListSearch(SearchTerm::from($request->string('q')->value()), ! $request->filled('cursor'), self::searcher($request))
            : null;
    }

    /**
     * Who searches, for counting a term once a day per searcher: the token's account, or the
     * address of a guest. It names a cache key, hashed, for a day; it is never stored.
     */
    public static function searcher(Request $request): string
    {
        $user = $request->user('sanctum');

        return $user instanceof User ? "user:{$user->id}" : 'ip:'.$request->ip();
    }
}
