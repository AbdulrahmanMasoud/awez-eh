<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Search\SearchVocabulary;
use App\Support\Search\TrigramEngine;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Laravel\Scout\EngineManager;

/**
 * Search's wiring: our Scout engine `pgtrgm`, which `scout.driver` names by default.
 */
final class SearchServiceProvider extends ServiceProvider
{
    public const string ENGINE = 'pgtrgm';

    public function boot(): void
    {
        resolve(EngineManager::class)->extend(self::ENGINE, fn (): TrigramEngine => new TrigramEngine(
            new SearchVocabulary,
            Config::float('awez.search.similarity_threshold'),
            Config::integer('awez.search.word_forms'),
        ));
    }
}
