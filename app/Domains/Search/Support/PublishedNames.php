<?php

declare(strict_types=1);

namespace App\Domains\Search\Support;

use App\Domains\Places\Actions\ListPublishedPlaceNames;
use App\Domains\Search\Enums\SuggestionType;
use App\Domains\Services\Actions\ListPublishedProviderNames;
use App\Support\Text\SearchText;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * The names of published places and craftsmen, which search offers while a resident types.
 * Kept in the cache with their words already normalized, so offering them costs no query; a
 * place or a craftsman approved now is offered within the minutes the list is kept.
 */
final readonly class PublishedNames
{
    public const string CACHE_KEY = 'search:published-names';

    private const int SECONDS_PER_MINUTE = 60;

    public function __construct(private ListPublishedPlaceNames $placeNames, private ListPublishedProviderNames $providerNames) {}

    /**
     * Places first, then craftsmen.
     *
     * @return list<ReferenceName>
     */
    public function all(): array
    {
        $names = [];

        foreach ($this->cached() as [$type, $id, $name, $words]) {
            $names[] = new ReferenceName(SuggestionType::from($type), $id, $name, $name, [], $words);
        }

        return $names;
    }

    /**
     * @return list<array{string, string, string, list<string>}>
     */
    private function cached(): array
    {
        /** @var list<array{string, string, string, list<string>}> $rows */
        $rows = Cache::remember(self::CACHE_KEY, Config::integer('awez.search.names.cached_minutes') * self::SECONDS_PER_MINUTE, function (): array {
            $limit = Config::integer('awez.search.names.limit');
            $rows = [];

            foreach ($this->placeNames->handle($limit) as $id => $name) {
                $rows[] = [SuggestionType::Place->value, $id, $name, SearchText::allWords($name)];
            }

            foreach ($this->providerNames->handle($limit) as $id => $name) {
                $rows[] = [SuggestionType::Provider->value, $id, $name, SearchText::allWords($name)];
            }

            return $rows;
        });

        return $rows;
    }
}
