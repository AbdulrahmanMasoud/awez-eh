<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Search;

use App\Support\Search\ListSearch;
use App\Support\Search\SearchTerm;

/**
 * What a list answers about its `q`, under `meta.search`: the term as it was compared, and a
 * hint when nothing of it could be compared.
 */
final class SearchMeta
{
    /**
     * @return array{meta?: array{search: array{term: string, hint: string|null}}}
     */
    public static function of(?ListSearch $search): array
    {
        return $search instanceof ListSearch ? ['meta' => ['search' => self::fields($search->term)]] : [];
    }

    /**
     * @return array{term: string, hint: string|null}
     */
    public static function fields(SearchTerm $term): array
    {
        return [
            'term' => $term->text(),
            'hint' => $term->isEmpty() ? (string) __('search.hints.too_short') : null,
        ];
    }
}
