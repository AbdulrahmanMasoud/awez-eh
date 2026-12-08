<?php

declare(strict_types=1);

return [

    /*
    | Times are stored and computed in UTC (app.timezone). Presentation code converts to this zone,
    | and places' opening hours are wall-clock times in it.
    */
    'display_timezone' => 'Africa/Cairo',

    /*
    | The languages the API answers in. The default is app.locale (Arabic).
    */
    'locales' => ['ar', 'en'],

    /*
    | Requests per minute for the `api` rate limiter. Guests are counted per IP address, and
    | many residents share one: Egyptian mobile networks put customers behind shared addresses.
    */
    'rate_limits' => [
        'api' => [
            'per_user_per_minute' => (int) env('AWEZ_API_RATE_LIMIT_PER_USER', 60),
            'per_ip_per_minute' => (int) env('AWEZ_API_RATE_LIMIT_PER_IP', 300),
        ],
        // Asking an owner's number (POST /api/v1/{properties,providers,...}/{id}/contact), all kinds together.
        'contact' => [
            'per_user_per_hour' => (int) env('AWEZ_CONTACT_RATE_LIMIT_PER_HOUR', 30),
        ],
        // GET /api/v1/search/suggest is asked while typing, a few times a second.
        'suggest' => [
            'per_user_per_minute' => (int) env('AWEZ_SUGGEST_RATE_LIMIT_PER_USER', 120),
            'per_ip_per_minute' => (int) env('AWEZ_SUGGEST_RATE_LIMIT_PER_IP', 600),
        ],
    ],

    /*
    | Craftsmen (step 2.3).
    |
    | The default order of the public list is a Bayesian average: every craftsman starts as if they
    | had `prior_count` reviews adding up to `prior_stars` stars (5 reviews of 4 stars), so one
    | five-star review does not rank a newcomer first. The expression index
    | `providers_published_rating_index` holds these two numbers: change them with a migration that
    | rebuilds it (a test compares the index with this file).
    |
    | The images of a national ID are deleted this many days after the verification is decided.
    */
    'services' => [
        'rating' => [
            'prior_count' => 5,
            'prior_stars' => 20,
        ],
        'verification' => [
            'documents_kept_days' => 30,
        ],
    ],

    /*
    | Places. The proof behind a claim of a place (photos of the shop's sign or its commercial
    | register) is deleted this many days after the claim is decided (DECISIONS 130).
    */

    'places' => [
        'claims' => [
            'proof_kept_days' => 30,
        ],
    ],

    /*
    | Demo content (DemoContentSeeder: local and testing, or production through `awez:demo:load`).
    | Photos go through the real cleaning and conversion path, which takes a while, so the test
    | suite leaves them out.
    */
    'demo' => [
        'photos' => (bool) env('AWEZ_DEMO_PHOTOS', true),
        // `awez:demo:load` may load the demo city in production only while this is on, and only
        // after a typed confirmation (step 4.5). Turn it off again once the demo is loaded.
        'allow_in_production' => (bool) env('AWEZ_ALLOW_DEMO_CONTENT', false),
    ],

    /*
    | The account that owns brokered properties whose owners have no account of their own
    | (`awez:platform-account` creates it once). Nobody signs in with it: it has no password, no
    | Google or Apple account and no phone.
    */
    /*
    | How many items one account may save. The app marks saved items on every list from the
    | account's whole set, read once per request, so the set is kept small.
    */
    'favorites' => [
        'per_account' => 500,
    ],

    'platform_account' => [
        'email' => env('AWEZ_PLATFORM_ACCOUNT_EMAIL', 'platform@awezeh.com'),
    ],

    /*
    | pg_trgm similarity from which a normalized search term matches a normalized text.
    | Below pg_trgm's own default (0.3): two swapped letters in a short word score 0.27, and
    | unrelated words score under 0.1 (DECISIONS.md, tests/Feature/Support/TrigramThresholdTest.php).
    */
    'search' => [
        'similarity_threshold' => 0.25,
        // How many known words a typed word may stand for: itself and its nearest spellings.
        'word_forms' => 10,
        // The best matches a list with `q` pages through; a term that matches more is too broad to page.
        'max_hits' => 500,
        // GET /api/v1/search: how many of each kind.
        'top_per_area' => 5,
        'suggestions' => 8,
        // The names of published places and craftsmen offered while typing: how many of each
        // kind, and how long the list is kept before it is read again.
        'names' => [
            'limit' => 2000,
            'cached_minutes' => 10,
        ],
        // What people searched for (table search_terms, shown to admins only): kept this long.
        'terms' => [
            'keep_days' => 180,
        ],
    ],

    /*
    | Sign-in with Google and Apple (ADR 0003): the app gets an ID token natively and the API
    | verifies it against the provider's published keys. Client ids are comma-separated: Google's
    | Android, iOS and web clients; Apple's bundle id (and a services id, if a web sign-in comes).
    |
    | `fake` accepts `fake:<email>` as an ID token, for real runs before the clients exist. The app
    | refuses to boot with it outside local and testing.
    */
    'sign_in' => [
        'fake' => (bool) env('AWEZ_SIGN_IN_FAKE', false),
        'leeway_seconds' => 60,
        // When the keys' response gives no max-age.
        'keys_cache_seconds' => 3600,
        'google' => [
            'client_ids' => array_values(array_filter(explode(',', (string) env('AWEZ_GOOGLE_CLIENT_IDS', '')))),
            'keys_url' => 'https://www.googleapis.com/oauth2/v3/certs',
            'issuers' => ['accounts.google.com', 'https://accounts.google.com'],
        ],
        'apple' => [
            'client_ids' => array_values(array_filter(explode(',', (string) env('AWEZ_APPLE_CLIENT_IDS', '')))),
            'keys_url' => 'https://appleid.apple.com/auth/keys',
            'issuers' => ['https://appleid.apple.com'],
        ],
    ],

    /*
    | Confirming a resident's mobile number (ADR 0003), and signing in with it (step 4.5).
    | `log` writes the code to the `phone_verification` log channel and is refused outside
    | local and testing, where it is the default. Anything else (`settings`, the default
    | elsewhere) lets the panel's sign-in settings choose: `whatsapp_inbound` (step 4.3b)
    | confirms the number that sends the code to our WhatsApp number, `static_code` takes the
    | code the owner set. Each limit allows `max` starts in `minutes`.
    */
    'phone_verification' => [
        'driver' => env('AWEZ_PHONE_VERIFICATION_DRIVER', in_array(env('APP_ENV'), ['local', 'testing'], true) ? 'log' : 'settings'),
        'code_length' => 6,
        'expires_minutes' => 10,
        'max_attempts' => 5,
        'rate_limits' => [
            'phone' => [['max' => 3, 'minutes' => 10], ['max' => 10, 'minutes' => 1440]],
            'user' => [['max' => 5, 'minutes' => 60]],
            'ip' => [['max' => 20, 'minutes' => 60]],
        ],
    ],

    /*
    | Our WhatsApp business number on Meta's Cloud API (step 4.3b, ADR 0003). `number` is the
    | number residents write to, in digits with the country code (201012345678): it goes into the
    | wa.me link. The webhook checks deliveries with `app_secret` and answers Meta's first check
    | with `verify_token`. Replies go through `client`: `log` writes them to the `whatsapp` log
    | channel, `cloud` sends them with `phone_number_id` and `access_token`. None of these is ever
    | committed or logged.
    */
    'whatsapp' => [
        'number' => env('AWEZ_WHATSAPP_NUMBER'),
        'app_secret' => env('AWEZ_WHATSAPP_APP_SECRET'),
        'verify_token' => env('AWEZ_WHATSAPP_VERIFY_TOKEN'),
        'client' => env('AWEZ_WHATSAPP_CLIENT', 'log'),
        'phone_number_id' => env('AWEZ_WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('AWEZ_WHATSAPP_ACCESS_TOKEN'),
        'graph_url' => env('AWEZ_WHATSAPP_GRAPH_URL', 'https://graph.facebook.com/v23.0'),
        // A number that sends this many wrong codes in an hour is not matched again that hour.
        'wrong_codes_per_hour' => 5,
        // Stored messages are deleted after this many days.
        'keep_days' => 30,
    ],

    /*
    | Push notifications (step 3.4). `log` writes what would be sent to the `push` log channel, with
    | the token masked; `fcm` sends through Firebase Cloud Messaging and needs the project's service
    | account: FIREBASE_CREDENTIALS is the path of its JSON file or the JSON itself, and
    | FIREBASE_CREDENTIALS_BASE64 the same JSON in base64 (for hosts that take one-line values).
    | Never committed, never logged.
    */
    'push' => [
        // `none` keeps notifications in the app and sends nothing, until Firebase exists (step
        // 4.5); `log` is for local and testing only, where it is the default.
        'driver' => env('AWEZ_PUSH_DRIVER', in_array(env('APP_ENV'), ['local', 'testing'], true) ? 'log' : 'none'),
        'queue' => 'notifications',
        'firebase_credentials' => env('FIREBASE_CREDENTIALS_BASE64') === null
            ? env('FIREBASE_CREDENTIALS')
            : json_decode((string) base64_decode((string) env('FIREBASE_CREDENTIALS_BASE64'), true), true),
    ],

    /*
    | Photos and documents (spatie/laravel-medialibrary). Every collection takes its disk from here,
    | so moving to Cloudflare R2 is `.env` only: MEDIA_DISK=r2 and MEDIA_PRIVATE_DISK=r2_private.
    | Public files are served by URL; private ones (agreements' documents) only through a signed URL
    | an admin asks for. Limits an admin may tune are in MediaSettings, not here.
    */
    'media' => [
        'disk' => env('MEDIA_DISK', 'public'),
        'private_disk' => env('MEDIA_PRIVATE_DISK', 'local'),
        // The conversions run on their own queue, so a burst of uploads never delays notifications.
        'queue' => 'media',
        // The cleaned original: upright, no metadata, at most this many pixels on its long side.
        'max_long_side' => 2560,
        'jpeg_quality' => 85,
        // Refused before decoding: a small file can declare a huge canvas (a decompression bomb).
        // 120 megapixels lets a 108 MP phone photo through.
        'max_pixels' => 120_000_000,
        // Widths of the WebP conversions, never enlarged.
        'conversions' => [
            'thumb' => 480,
            'large' => 1600,
        ],
        'webp_quality' => 80,
        'pending_upload_hours' => 24,
        'signed_url_minutes' => 5,
    ],

    /*
    | A signed-in request writes `last_seen_at` when the stored one is older than this.
    */
    'accounts' => [
        'last_seen_every_minutes' => 5,
    ],

    /*
    | The PWA and the public pages (step 4.0). `app_origins` are the only origins the API answers
    | cross-origin (comma separated, scheme and host, no path); `app_url` is where "open in the
    | app" leads. Share links are built on APP_URL.
    */
    'web' => [
        'app_origins' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('AWEZ_WEB_APP_ORIGINS', ''))))),
        'app_url' => env('AWEZ_WEB_APP_URL', env('APP_URL', 'http://localhost')),
        // Listings on one index page, and on one page of the sitemap's query.
        'index_page_size' => 24,
        // The newest listings of each kind the sitemap names (a sitemap file holds 50,000 URLs).
        'sitemap_listings_per_kind' => 10_000,
        // Browsers and link previews may keep a public page this long.
        'page_cache_seconds' => 300,
        // Once the website draws listings itself (with their preview tags), a share page of a
        // published listing answers a 301 to its address there (`app_url`/properties/{id} and the
        // like) instead of drawing it here. Anything not published still answers the 404 page.
        'redirect_share_pages' => (bool) env('AWEZ_WEB_REDIRECT_SHARE_PAGES', false),
    ],

    /*
    | What the app asks at start (GET /api/v1/app/config).
    */
    'app' => [
        // Older versions are told to update. Semantic version, compared by the app.
        'min_version' => env('AWEZ_APP_MIN_VERSION', '1.0.0'),
        // The support number, digits with the country code (201012345678), or nothing.
        'support_whatsapp' => env('AWEZ_SUPPORT_WHATSAPP'),
        'config_cache_seconds' => 300,
    ],

    /*
    | Switches for whole features. Off: the app hides it and the API refuses it.
    */
    'features' => [
        'urgent' => (bool) env('AWEZ_FEATURE_URGENT', true),
    ],

    /*
    | Behind a proxy (step 4.4). Dokploy's Traefik reaches the app on Docker's private networks:
    | only an address in `trusted_proxies` may say who the visitor is and that the request came
    | over HTTPS. Behind Cloudflare's proxy, Traefik hands the app the Cloudflare address it saw;
    | the visitor is then read from CF-Connecting-IP, only when that address is in these ranges.
    | Copied from https://www.cloudflare.com/ips-v4 and https://www.cloudflare.com/ips-v6 on the
    | date below; never fetched at runtime.
    */
    'http' => [
        'trusted_proxies' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('TRUSTED_PROXIES', '10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,fc00::/7'))))),
        'cloudflare' => [
            'ranges_taken_on' => '2026-11-08',
            'ranges' => [
                '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
                '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
                '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
                '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
                '2a06:98c0::/29', '2c0f:f248::/32',
            ],
        ],
    ],

    /*
    | The commit the production image was built from (the deploy workflow); `/up` names it in
    | X-Revision and Sentry as the release. Empty in local builds.
    */
    'release' => [
        'revision' => (string) env('APP_REVISION', ''),
    ],

    /*
    | The API docs (Scribe), generated when the image is built and served read-only at /docs when
    | this is on. Off by default: on for the app's developers.
    */
    'docs' => [
        'enabled' => (bool) env('AWEZ_API_DOCS', false),
    ],

    /*
    | The nightly database backup (docs/DEPLOY.md, Backups): a pg_dump and its manifest on the
    | `backups` disk, which is R2 when BACKUP_S3_BUCKET is set and the server's volume until then.
    | The newest backup of each of the last `keep_daily` days and `keep_weekly` weeks is kept.
    | `drill` is the throwaway database the restore drill fills and empties.
    */
    'backups' => [
        'at' => (string) env('BACKUP_AT', '03:15'),
        'timezone' => (string) env('BACKUP_TIMEZONE', 'Africa/Cairo'),
        'keep_daily' => (int) env('BACKUP_KEEP_DAILY', 14),
        'keep_weekly' => (int) env('BACKUP_KEEP_WEEKLY', 8),
        'disk' => 'backups',
        'remote' => filled(env('BACKUP_S3_BUCKET')),
        // Where pg_dump writes before the upload, and the drill downloads to.
        'work_path' => storage_path('backups/work'),
        'timeout_seconds' => 1800,
        'drill' => [
            'host' => env('RESTORE_DB_HOST'),
            'port' => (int) env('RESTORE_DB_PORT', 5432),
            'database' => env('RESTORE_DB_DATABASE'),
            'username' => env('RESTORE_DB_USERNAME'),
            'password' => env('RESTORE_DB_PASSWORD'),
        ],
    ],

];
