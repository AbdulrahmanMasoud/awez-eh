<?php

declare(strict_types=1);

use App\Providers\SearchServiceProvider;

// Invariant 6: text search goes through Laravel Scout, and through one door. Whoever needs a
// search asks App\Support\Search (TextSearch, SearchableText); nothing else names Scout, so the
// engine can change by configuration alone.
arch('only the search support and its provider use Scout')
    ->expect('Laravel\Scout')
    ->toOnlyBeUsedIn(['App\Support\Search', SearchServiceProvider::class]);

arch('the search support does not depend on any domain')
    ->expect('App\Support\Search')
    ->not->toUse(['App\Domains', 'App\Http', 'App\Filament']);
