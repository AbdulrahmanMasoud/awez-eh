# Architecture

## 1. What the system does

One city app with five kinds of content, one way to ask for anything, and the tools to trust the people behind it.

| Area | What a resident does | What the platform does |
| --- | --- | --- |
| Real estate | Browses sale, rent, land and commercial listings, on a list or a map; compares; books a viewing | Brokers listings it has a written agreement for, hides the owner's number, records every lead, takes a commission |
| Services | Finds a craftsman by trade and rating; books a visit; asks for "a craftsman in 30 minutes" | Verifies craftsmen, dispatches urgent requests to the nearest available ones, keeps reviews honest |
| Places | Finds restaurants, shops and pharmacies open now and near; sees menus and offers; sends a prescription photo | Publishes places and their offers; the duty pharmacy of the night |
| Marketplace | Buys and sells second-hand items | Moderates listings |
| Requests | Writes "what do you want" when search finds nothing | Routes the request to matching advertisers and craftsmen, who reply |
| City guide | Emergency numbers, transport, news, later market prices and outages | Admins publish and update it |

Across them: chat between a resident and an advertiser, bookings with a status timeline, reviews after a finished booking only, favorites, search alerts, notifications, featured listings, an advertiser dashboard and a craftsman mode.

## 2. Components

```
Mobile app (Expo, later)  ─┐
Filament admin panel      ─┼──>  Laravel (API /api/v1, Sanctum, Queues, Scheduler, Reverb later)
Public pages (share, index) ┘          │
                                       ├── PostgreSQL 18 + PostGIS + pg_trgm
                                       ├── Redis (cache, queues)
                                       ├── Cloudflare R2 (images, two sizes)
                                       ├── Google and Apple sign-in, WhatsApp Cloud API (phone confirmation)
                                       └── Firebase Cloud Messaging (push)
```

Added only when measured need appears (`docs/BUILD_PLAN.md`, Phase 6): Horizon, Meilisearch (through Scout), Octane.

## 3. Domains and their tables

| Domain | Tables |
| --- | --- |
| Identity | `users`, `user_blocks`, `social_accounts`, `phone_verifications`, `whatsapp_events`, `device_tokens`, `personal_access_tokens`, `roles`, `permissions` (and their pivots), `activity_log` |
| Geography | `cities`, `districts` |
| RealEstate | `properties`, `property_agreements` |
| Services | `trades`, `providers`, `provider_trades`, `provider_prices` |
| Places | `place_categories`, `places`, `place_items`, `place_offers`, `opening_hours`, `place_claims` |
| Marketplace | `used_items` |
| Requests | `requests`, `request_replies`, `request_matches` |
| Conversations | `conversations`, `messages` |
| Bookings | `bookings`, `booking_events` |
| Reviews | `reviews` |
| Favorites | `favorites` |
| Alerts | `search_alerts` |
| Notifications | `notifications` (Laravel's) |
| Moderation | `reports`, moderation status columns on owned content, `hidden_at` on what reports hide (`requests`, `request_replies`) |
| Commissions | `leads`, `commission_entries` |
| Promotions | `featured_packages`, `featured_placements` |
| CityGuide | `guide_entries`, `duty_pharmacies`, `news_items` |
| Search | `search_terms`, `search_words` |
| Media | `media` (spatie/laravel-medialibrary), `pending_uploads`, `settings` (spatie/laravel-settings, every domain's admin-tuned values) |

## 4. Identity and access

- **Sign-in** is with Google, Apple or the phone number (ADR 0003, ADR 0010). For Google and Apple the app gets an ID token natively; the API verifies it against the provider's published keys (`IdentityTokenVerifier`) and finds the user by `social_accounts (provider, subject)`, else by a verified email, else creates one. Phone sign-in (`auth/phone/start`, `auth/phone/verify`, and for WhatsApp `auth/phone/challenges/{id}`, polled until the code arrives from that number) finds the account whose confirmed number it is, else creates one with the number already confirmed. No passwords and no paid SMS.
- **Launch switches** (`SignInSettings`, the panel's إعدادات الدخول, ADR 0010): each sign-in method on or off (at least one on), and how a number is confirmed: `whatsapp_inbound`, or `static_code`, a code the owner sets (hashed), for an allow-list or explicitly any number, ending by itself within 30 days (`EndStaticCode`, every five minutes). Every use of the static code is in the `access` log, the number masked. `AWEZ_PHONE_VERIFICATION_DRIVER=log` still overrides the settings in development.
- **Tokens:** each device gets a Sanctum personal access token named after it; signing in again on the same device replaces it. A device's push token (`device_tokens`) belongs to its access token and goes with it. Tokens are revoked on sign-out and on account deletion.
- **The phone number** is confirmed separately, through `PhoneVerifier`: a `log` driver during development (the code goes to its own log channel) and `whatsapp_inbound` for real residents: the app opens a chat with our WhatsApp number with a ready message holding a one-time code, the signed webhook (`POST /webhooks/whatsapp`) stores the message in `whatsapp_events`, and a job confirms the number it came from and answers in the chat through `WhatsappClient`. `phone_verifications` holds the hashed codes (none for the static code), is what the rate limits count (`PhoneStartLimits`: by number, account and address), and holds sign-ins too (`purpose` = `sign_in`, no account until the code is right). `users.phone` holds only a confirmed number.
- **Statuses:** an account is `active`, `suspended` (refused on every signed-in route) or `deleted`.
- **Deleting an account anonymizes it** (DECISIONS 72): the row stays, because conversations, bookings, reviews and leads point at it. Its sign-in links, tokens and personal data go, and each domain archives or deletes its own content through its own Action (brokered properties are archived and kept).
- **Roles:** every user is a resident; a user is also an advertiser (owns listings or places) and a provider (has a craftsman profile) by what they own, not by a column. Admins sign in to the Filament panel at `/admin` with email, password and a required authenticator app, and hold admin roles (`super_admin`, `moderator`, `data_entry`, `sales`) through `spatie/laravel-permission`, named the way Filament Shield names permissions. An admin permission counts only inside the panel: through the API an admin is a resident (DECISIONS 86). Admins are made with `awez:create-admin`.
- **Activity log:** every admin action is recorded (`activity_log`, log `admin`): who, what, which record, why, before and after, never personal data.
- Ownership is enforced by Policies (ADR 0002). The account endpoints take no user id: they answer for the token's own account.

## 5. Photos and documents

- **Cleaned before stored** (ADR 0007): every image is decoded and written again as JPEG, upright, without metadata (location, camera, names), at most 2560 px on its long side. JPEG, PNG and WebP are accepted by content; HEIC is not (no decoder in the container).
- **Two sizes in WebP**, `thumb` (480 px wide) and `large` (1600 px), made on the `media` queue. They are a photo's only public URLs: its original stays on the private disk.
- **Private documents** (agreements' scans, the images of a national ID behind a craftsman's verification) have no public form; an allowed admin opens one through a signed URL for 5 minutes, logged each time. ID images are sent straight to their own endpoint, never through the uploads that get public sizes, and are deleted 30 days after the decision (DECISIONS 122).
- **Uploading ahead of the listing:** the app uploads to `POST /api/v1/uploads` (a pending upload, the uploader's for 24 hours), then sends the uploads' ids when it creates the listing; `AttachUploads` hands the files over in order, within the collection's limit. An hourly job deletes what was never attached.
- **Storage** is configuration: the local disks now, Cloudflare R2 (`r2`, `r2_private`) when `.env` says so.
- Collections and their limits are declared on each model (`InteractsWithMediaCollections`); the limits are `MediaSettings`, edited on إعدادات الصور.

## 6. Content lifecycle

`draft → pending_review → published → (paused | sold/rented | rejected | archived)`. Transitions are Actions in the owning domain; each writes an activity log entry. Only `published` rows are visible in public endpoints. Properties, providers, places and used items are moderated this way; requests are not reviewed: they show as soon as they are written, while open and not expired, to the accounts they are matched to (or to every signed-in resident, for the public areas); a text filter, limits and reports handle abuse (DECISIONS 146 to 149).

- **One machine, each domain's Actions** (ADR 0008): `ContentStatusMachine` decides every move for every kind. The owner submits, pauses, resumes, marks sold or rented (by the content's deal) and archives. A moderator approves, rejects and takes down, with a reason the owner reads in a database notification. A paused listing edited while paused, and a rejected one, go through review again. The domain's own Actions apply the move, log it (`admin` or `content` log) and dispatch an event after commit.
- **Edits:** each domain names the fields that keep published content public (`ContentEditPolicy`): a property's price; a craftsman's price list and service radius. Any other change, or a new photo, sends it back to `pending_review` and off the public lists until approved; removing or reordering photos never does (DECISIONS 108 and 120).
- **Shared pieces** (ADR 0009): the transition (`ChangeContentStatus`), the edit (`EditContent`), the contact reveal, the owner's status fields, the review notification, the policy answers and the panel's review screens are written once in Moderation and used by every kind.
- **The review queue** (المراجعة) shows each kind registered as a `ReviewableKind`, oldest first; so does the dashboard's محتاج قرارك.

### Craftsmen in the API

- A craftsman's profile is one per account, at `/me/provider`: create, read, edit, submit, pause, resume, archive. The routes take no id. Trades (1 to 5, one primary), the price list (Money, replaced as a whole), the pin, the service radius (1 to 30 km), a picture and work photos from uploads.
- Public: `GET /providers` (filters by trade, district, verified, and "reaches this point" by each craftsman's own radius; sorts by a Bayesian rating, the nearest, jobs done, the newest), `GET /providers/{id}`, `POST /providers/{id}/contact`, `GET /services/options` (cached until a trade or a district changes).
- Verification is apart from moderation: `POST /me/provider/verification` with the ID's images, decided by a moderator on the craftsman's page in the panel; the public profile shows only `verified`.
- The panel: الصنايعية (status tabs, a tab of verification requests, the craftsman's page) and the kind in المراجعة.

### Requests in the API

- A resident writes a request (`POST /requests`: an area, a trade or a category of places, text, an optional budget, a district or a pin, up to 3 photos). It is not reviewed. A text filter (`ContactFilter`) refuses phone numbers and links; settings limit open requests per account and new ones a day (`RequestsSettings`). It expires after 7 days (an hourly job, `ExpireRequests`).
- **Matching** (`MatchRequest`, run by the queued job `MatchRequestToAdvertisers` after the request is committed): one `INSERT ... SELECT` into `request_matches`, measured by PostGIS. Services: published craftsmen of the trade whose own radius reaches the point. Places: owners of published places of the category in the district or within the settings' distance. Real estate: owners of published, non-brokered properties there, of the purpose the text names. Marketplace and other: nobody; they are a public feed. Each match is told once (`notified_at` is claimed before the notification is written).
- **Who reads a request** (`ServiceRequestPolicy`): its owner always; while it is open, the accounts it was matched to, or every signed-in resident for the public areas. Anyone else gets 404. Feeds: `GET /me/requests`, `GET /requests/for-me` (my matches, marks them seen), `GET /requests/open` (the public areas, with `q`). Requests are not in `GET /search`.
- **Replies** are private: one per account per request (`POST`, then `PATCH` while the request is open); the owner sees all, a replier only their own. A reply links to its writer's craftsman profile and places. No request or reply answer carries a phone number.
- The panel: الطلبات under النشاط (close with a reason, match again wider, and, for the sales team, real-estate requests answered as the platform), طلبات من غير رد on the dashboard, إعدادات الطلبات.

### Places in the API

- A place (restaurant, shop, pharmacy) is entered by the team in the panel with no owner, or added by its owner through the API; both wait for review. Its phone, WhatsApp number and exact location are public: they are the business's, not a person's (DECISIONS 128). `GET /api/v1/places` filters by category (a parent includes its subcategories), district, distance, delivery, a running offer and "open now", which is a scope answered in SQL from `opening_hours` (Cairo wall-clock times) and proven equal to `OpeningHoursCalculator` (DECISIONS 127). Hours, items (under optional headings, in the owner's order) and offers (5 not ended at most, a setting) have their own owner endpoints and are never reviewed.
- A place nobody owns is claimed with a note and private proof images (`place_claims`); a moderator approves, which sets `places.user_id`, or rejects with a reason. Private images kept only for a decision (a craftsman's ID, a claim's proof) are deleted 30 days after it by one daily job, `DeleteDecidedDocuments`, which runs each domain's Action tagged `DeletesDecidedDocuments`.
- The panel: الأماكن (data entry adds places and edits the unowned ones, with a week editor and items and offers; moderators approve), طلبات الملكية, the kind in المراجعة, and bulk approve there for every kind.

### Real estate in the API

- Public: `GET /properties` (filters, sorts, cursor pages; partial indexes on published rows), `GET /properties/{id}` (counts a view), `GET /real-estate/options` (cached until a district changes). The location is rounded to about 100 m for everyone but the owner (DECISIONS 109). A brokered property's advertiser is the platform, and asking its owner's number answers `contact_through_platform`.
- The owner's: create (from uploads, as a draft or sent to review), edit (`photos` is the whole ordered list), submit, pause, resume, sold, rented, archive, and `GET /me/properties` with `allowed_actions`. Limits are `RealEstateSettings`.
- The panel: العقارات (status tabs, the property's page with its point, owner, history and allowed moves), brokered properties created by sales with their agreements (a relation manager: record and view, never edit or delete), and the platform account (`awez:platform-account`) for owners without one.

## 7. Search and location

- **Text search goes through Laravel Scout** (`TextSearch` is the one place that asks it), with an engine of our own, `pgtrgm` (`TrigramEngine`), chosen by `SCOUT_DRIVER`. It searches PostgreSQL itself: the `search_text` column of each searchable table and its `pg_trgm` GIN index, with no service to run beside the database.
    - **What is compared.** `search_text` holds the model's searchable words (`SearchableText`, `SearchText`): normalized by `ArabicNormalizer`, without punctuation, without words under three letters, each word once, and without the article written onto a word (`للإيجار` is `ايجار`). A term is cut the same way (`SearchTerm`). A craftsman's text holds the names of the trades; a place's holds its category's names and its items' names.
    - **How.** A table of every distinct word of every `search_text` (`search_words`, `SearchVocabulary`) is asked which known words are like each typed word, by pg_trgm's similarity at `awez.search.similarity_threshold` (words far apart in length must be half alike). The rows that hold one of those words are found by a pattern the GIN trigram index answers. The rows found are those that match the most words of the term; they are ranked by the nearest word they hold, then by the list's own default order, then the newest. A term with no word of three letters finds nothing and answers a hint (DECISIONS 38, 39, 140 and 141).
    - **Who may be found.** Each searchable model says it twice: `shouldBeSearchable()` for an engine that keeps an index, and `LimitsSearch` as a query for ours. Moderated content is found only while published (`FoundWhenPublished`); requests while open; guide entries and news while published.
    - **Lists.** `q` on `GET /properties`, `/providers`, `/places` and `/used-items`: Scout answers the keys of the best matches among the rows the filters allow (500 at most) and their total; the list then reads those rows with its own query, so its filters, sorts (`relevance` is one, the default with `q`) and cursor pages work with any engine.
    - **`GET /search`** answers the trades, categories of places and districts a term names, then the best 5 of each of the four kinds with their totals. **`GET /search/suggest`** answers names and often-searched terms while typing, from the cache.
    - **What people searched for** is counted per term, area and day in `search_terms`, with nothing of who searched, kept 180 days, and read by the owner on اللي الناس دورت عليه.
    - Moving to Meilisearch is `SCOUT_DRIVER=meilisearch`, its host and key, and `scout:import` per model: every model indexes its `search_text` alone.
- Maps in the app use MapLibre with OpenStreetMap tiles from OpenFreeMap; residents pick a location by dropping a pin, so no paid geocoding is needed (ADR 0005).
- Locations are `geography(Point, 4326)` with GiST indexes. "Near me" and urgent dispatch use `ST_DWithin` and order by `ST_Distance`. For craftsmen, "near" means the craftsman's own service radius reaches the resident's point.

## 8. Commission protection

For a listing with `brokered = true`, the API never returns the owner's phone number, and the platform's staff answer its conversations and run its viewings: neither has a counterpart, so the owner never appears. Opening a chat or booking a viewing creates a `leads` row (resident, listing, channel, source) in the same transaction. A booking's status changes only through `MoveBooking`, which asks `BookingStateMachine`; a new time is a timeline step of its own kind (`RescheduleBooking`), not a status. Each step records on whose behalf it was made (`actor_role`: resident, counterpart, platform, system) beside the account that made it, so the API can name a side without naming a person. Leads, booking events and commission entries are append-only: PostgreSQL triggers refuse every update and delete, and a correction is a new row that voids an earlier one. A property's commission is the sum of its entries, never a stored number.

## 9. Notifications

Laravel Notifications with the `database` and `fcm` channels; no SMS. Until Firebase exists the push driver is `none`: notifications are written and read in the app, nothing is sent (`app/config`'s `push` tells the app not to ask for permission). Topics per city and district for broadcasts (the duty pharmacy, city news). Push is sent from queued jobs; a database notification alone (a review's outcome, DECISIONS 115) is written when its event fires, after the commit.

## 9b. The PWA and the public pages

The first version is a PWA on its own origin. The API answers cross-origin to that origin only (`config/cors.php`, origins from `AWEZ_WEB_APP_ORIGINS`), without credentials: a Bearer token in the `Authorization` header, never a cookie. `GET /api/v1/app/config` tells the app the minimum version, how phones are confirmed, the city, the feature switches, the support number and the photo limits (`media`, from `MediaSettings`).

Links spread in Facebook and WhatsApp groups, so every published listing has a public page on the API's domain: `/p/{id}` (property), `/c/{id}` (craftsman), `/s/{id}` (place), `/u/{id}` (used item), with Open Graph and Twitter tags, a 1200×630 JPEG (the `share` conversion of its first photo), the main facts, and a button into the PWA (`AWEZ_WEB_APP_URL/properties/{id}` and the like). `GET /api/v1/{resource}/{id}/share` gives the link and a ready WhatsApp message. Index pages per section and district (`/properties-for-rent`, `/craftsmen/{district}`), a home page, `sitemap.xml` (rebuilt hourly, served from the cache) and `robots.txt` make them findable. All of it is Blade without JavaScript, session or cookie (`routes/pages.php`), built by `App\Domains\Web` from published rows only and without ever loading a listing's owner. Once the website draws listings itself, `AWEZ_WEB_REDIRECT_SHARE_PAGES` turns a published listing's share page into a 301 to its address there (`OpenShared`); an unpublished one still answers the 404 page.

## 9c. Production

- One image (`Dockerfile`: PHP 8.5 with FPM, nginx, no development packages, the theme built in a Node stage, `www-data`), started four times by `compose.production.yaml`: `release` once per deploy, `web` on port 8080, `worker` (`default,notifications,media`) and `scheduler`, with PostgreSQL 18 + PostGIS and Redis. `docker/start` is the entry of each. Runbook: `docs/DEPLOY.md`.
- `App\Support\Deploy\ProductionChecks` lists every unsafe or missing setting by its environment name; `awez:check-production` stops each container on one, and the web app refuses to boot. What the sign-in settings turn on is checked too (`LaunchSwitches`: Google or Apple on needs its client ids, WhatsApp confirmation its three values); the command reads them from the database, and their first values from the environment when the settings do not exist yet, while the web boot checks the environment only.
- While a temporary switch is on (the static code, push off, Google off, demo accounts), every panel page starts with a yellow line naming it (`LaunchBanner`). `awez:demo:load` loads the demo city in production only with `AWEZ_ALLOW_DEMO_CONTENT=true` and a typed confirmation; its accounts are `users.is_demo`.
- `TrustConfiguredProxies` trusts `config('awez.http.trusted_proxies')` and believes `CF-Connecting-IP` only from Cloudflare's ranges. `/up` (`ShowHealthController`) reports the image's commit in `X-Revision`.
- `App\Domains\Operations` (no tables): `BackUpDatabase` (pg_dump from one snapshot, a manifest with every table's rows, retention by `BackupRetention`) on the `backups` disk, and `DrillRestore`, which restores the latest backup into a `RestoreTarget` and compares it with the manifest.
- Sentry is on only with a DSN; `ScrubSentryEvent` redacts every event and trace before it leaves. The Scribe docs are built in CI and served by `ShowApiDocsController` while `awez.docs.enabled`.

## 10. API conventions

- Base path `/api/v1`, JSON only (whatever the client sends as `Accept`), `Accept-Language: ar|en` with Arabic as the default, answered with `Content-Language`.
- Errors: `{ "message": "...", "code": "snake_case_code", "errors": { "field": ["..."] } }`. The message is translated; models, ids, exception messages and traces never reach the client (`App\Http\ApiExceptionRenderer`).
- Every request carries a `request_id` (`X-Request-Id` in and out), which Laravel's Context adds to each log line and to queued jobs.
- The `api` rate limiter counts signed-in users per user and guests per IP address.
- Lists: cursor pagination for feeds, page pagination for admin-like lists.
- Documentation is generated by Scribe from routes, Form Requests and Resources.
