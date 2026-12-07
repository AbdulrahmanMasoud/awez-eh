<?php

declare(strict_types=1);

return [

    /*
    | Only the API answers cross-origin, and only to the PWA's origins: the provider copies
    | config('awez.web.app_origins') into `allowed_origins` at boot (one place reads the `.env`).
    | Tokens are Bearer tokens, never cookies, so credentials are off and there is no CSRF
    | surface. The share pages, the webhooks and the admin panel are same-origin only.
    */
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => [],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Authorization', 'Accept', 'Accept-Language', 'Content-Type', 'X-Request-Id'],

    'exposed_headers' => ['X-Request-Id', 'Retry-After', 'Content-Language'],

    // A browser asks again after an hour.
    'max_age' => 3600,

    'supports_credentials' => false,

];
