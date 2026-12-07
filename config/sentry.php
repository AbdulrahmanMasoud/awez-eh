<?php

declare(strict_types=1);

use App\Support\Logging\ScrubSentryEvent;

/*
| Error tracking (step 4.4). Off until SENTRY_LARAVEL_DSN is set: nothing is sent, in any
| environment. See https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/.
*/
return [

    // An empty value is no DSN: Sentry stays off.
    'dsn' => env('SENTRY_LARAVEL_DSN') ?: null,

    // The commit the image was built from (the deploy workflow), so an error names its deploy.
    'release' => env('APP_REVISION') ?: null,

    // Left empty, the app's environment (APP_ENV).
    'environment' => env('SENTRY_ENVIRONMENT'),

    'sample_rate' => env('SENTRY_SAMPLE_RATE') === null ? 1.0 : (float) env('SENTRY_SAMPLE_RATE'),

    // Slow requests: the share of requests and queued jobs traced (0.1 is one in ten). Unset: none.
    'traces_sample_rate' => env('SENTRY_TRACES_SAMPLE_RATE') === null ? null : (float) env('SENTRY_TRACES_SAMPLE_RATE'),

    // No personal data: no addresses, cookies or account details are attached by the SDK, a
    // request's body is never sent, and what is sent passes ScrubSentryEvent first.
    'send_default_pii' => false,
    'max_request_body_size' => 'never',
    // Named as text, never as closures: `config:cache` cannot store a closure.
    'before_send' => ScrubSentryEvent::class.'::beforeSend',
    'before_send_transaction' => ScrubSentryEvent::class.'::beforeSendTransaction',

    // The app's own logs stay in the container's output; Sentry gets errors and traces only.
    'enable_logs' => false,

    'ignore_transactions' => [
        '/up',
    ],

    'breadcrumbs' => [
        'logs' => true,
        'cache' => false,
        'livewire' => true,
        'sql_queries' => true,
        // Never: a binding is a phone number, an email or a token.
        'sql_bindings' => false,
        'queue_info' => true,
        'command_info' => true,
        'http_client_requests' => true,
        'notifications' => true,
    ],

    'tracing' => [
        'queue_job_transactions' => true,
        'queue_jobs' => true,
        'sql_queries' => true,
        'sql_bindings' => false,
        'sql_origin' => true,
        'sql_origin_threshold_ms' => 100,
        'views' => true,
        'livewire' => true,
        'http_client_requests' => true,
        'http_client_requests_origin' => true,
        'http_client_requests_origin_threshold_ms' => 250,
        'cache' => false,
        'redis_commands' => false,
        'redis_origin' => true,
        'notifications' => true,
        'missing_routes' => false,
        'continue_after_response' => true,
        'default_integrations' => true,
    ],

];
