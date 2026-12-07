<?php

declare(strict_types=1);

return [

    /*
    | The search engine. `pgtrgm` is ours (App\Support\Search\TrigramEngine): PostgreSQL's own
    | trigram search over the `search_text` columns, with nothing to run beside the database.
    | Every search goes through Scout (invariant 6), so `meilisearch` here, with its host and key
    | below and `php artisan scout:import` per model, moves search without a code change.
    */
    'driver' => env('SCOUT_DRIVER', 'pgtrgm'),

    'prefix' => env('SCOUT_PREFIX', ''),

    // `pgtrgm` keeps no index, so there is nothing to queue. Turn this on with an engine that does.
    'queue' => env('SCOUT_QUEUE', false),

    'after_commit' => true,

    'chunk' => [
        'searchable' => 500,
        'unsearchable' => 500,
    ],

    'soft_delete' => false,

    'identify' => false,

    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST', 'http://localhost:7700'),
        'key' => env('MEILISEARCH_KEY'),
        'index-settings' => [],
    ],

];
