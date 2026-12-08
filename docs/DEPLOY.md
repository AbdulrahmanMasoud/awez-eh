# Deploying Awez Eh

How the backend reaches the server, what the owner sets up once, and what to do on every later deploy. It was written with task 021 (step 4.4) and task 022 (step 4.5, the launch switches), which stop before any real deployment: nothing here has been run on a server yet. What was run is the same image and the same compose file on a laptop (Running it locally), and the report `docs/reports/021-production.md` has that run's output.

Names in angle brackets are the owner's to choose. `<api domain>` is the address the backend answers on (for example `api.awezeh.com`); `<app domain>` is the PWA's (for example `awezeh.com`).

## What runs

One image, `ghcr.io/abdulrahmanmasoud/awez-eh`, built by GitHub Actions after `ci` passes on `main` (`.github/workflows/deploy.yml`). `compose.production.yaml` starts it four times, with PostgreSQL and Redis beside it:

| Service | What it does |
| --- | --- |
| `release` | Runs once per deploy and exits: `awez:check-production`, `migrate --force`, `db:seed --class=ReferenceDataSeeder --force`, `awez:tune-database`. The others wait for it, so a failed migration leaves the old containers serving. |
| `web` | nginx and PHP-FPM on port 8080, as `www-data`. The only service the proxy reaches. |
| `worker` | `queue:work --queue=default,notifications,media`: one process, in that order. |
| `scheduler` | `schedule:work`: `routes/console.php` every minute, the nightly backup included. |
| `pgsql` | PostgreSQL 18 with PostGIS, created with a UTF-8 locale (pg_trgm reads Arabic letters as letters only then). |
| `redis` | Queues, cache and sessions, with an append-only file. |

No service publishes a host port. Volumes: `pgsql`, `redis`, `storage-app` (photos while the media disks are local) and `backups` (database backups while `BACKUP_S3_*` is unset).

**Deploying is manual.** The workflow builds and pushes; it never calls the server. The owner presses Deploy in Dokploy (Every deploy). DECISIONS 164.

## Before the first deploy: accounts and values

Production starts with the minimum below (step 4.5, ADR 0010); everything else is added later, each by setting its values and turning its switch on in the panel. Nothing below exists yet.

### The minimum now

1. **A server** with Dokploy (x86-64, 4 GB of memory or more, Docker's default networks). The image is built for `linux/amd64` only.
2. **Two DNS names** pointing at it: `<api domain>` for this backend, `<app domain>` for the PWA (its own repository and deploy).
3. **The values of section 4 (Environment variables)** but those marked "Later": the app key, the database, the domains, the platform account's address, the support number. No Google, Apple, Meta or Firebase value.

With only these, the panel's إعدادات الدخول (النظام) starts with phone sign-in on, Google and Apple off, and numbers confirmed with **the static code**, which has no code yet: set it after the first deploy (step 6). Push is `none`: notifications are kept in the app, nothing is sent. Every panel page says so in a yellow line until each is replaced.

### Added later, in this order

Each is independent; the order is the one that removes the yellow lines soonest.

1. **Meta's WhatsApp Cloud API** (task 019, confirming numbers and phone sign-in): a business number → `AWEZ_WHATSAPP_NUMBER` (digits with the country code); the Meta app's secret → `AWEZ_WHATSAPP_APP_SECRET`; a verify token you invent → `AWEZ_WHATSAPP_VERIFY_TOKEN`; for replies `AWEZ_WHATSAPP_CLIENT=cloud`, the number's id → `AWEZ_WHATSAPP_PHONE_NUMBER_ID` and a permanent system-user token → `AWEZ_WHATSAPP_ACCESS_TOKEN`. In Meta: WhatsApp → Configuration → Webhooks, callback `https://<api domain>/webhooks/whatsapp`, the verify token, the field `messages`. Deploy, then إعدادات الدخول → confirmation → **WhatsApp**. The static code ends then (or at its end date).
2. **Google sign-in** (ADR 0003): the OAuth client ids of the web, Android and iOS clients → `AWEZ_GOOGLE_CLIENT_IDS` (comma separated). Deploy, then إعدادات الدخول → **Google** on. Apple, when the iOS app ships: the bundle id → `AWEZ_APPLE_CLIENT_IDS`, then **Apple** on. The panel refuses either switch while its ids are missing.
3. **Firebase** (task 017, push): a project, its service account's JSON key → `FIREBASE_CREDENTIALS_BASE64` (`base64 -w0 key.json`), and `AWEZ_PUSH_DRIVER=fcm`. Deploy. The app asks residents for notification permission from then on.
4. **Cloudflare R2** (photos then leave the server's `storage-app` volume):
    - a public bucket for photos with a custom domain → `R2_BUCKET`, `R2_PUBLIC_URL`;
    - a private bucket for documents → `R2_PRIVATE_BUCKET`;
    - one API token limited to those two buckets (Object Read & Write) → `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, and the account's S3 endpoint → `R2_ENDPOINT`;
    - then `MEDIA_DISK=r2` and `MEDIA_PRIVATE_DISK=r2_private`. Photos uploaded before the switch stay on the volume: switch before real residents upload, or copy `storage/app/public` and `storage/app/private` to the buckets first (`rclone`).
    - a third bucket for backups with its own token → `BACKUP_S3_BUCKET`, `BACKUP_S3_ENDPOINT`, `BACKUP_S3_ACCESS_KEY_ID`, `BACKUP_S3_SECRET_ACCESS_KEY` (Backups).
5. **Sentry**: a Laravel project's DSN → `SENTRY_LARAVEL_DSN`. With no DSN the SDK sends nothing.

## First deploy, step by step

### 1. GHCR access on the server

The image is private, as the repository is.

1. GitHub → your profile → Settings → Developer settings → Personal access tokens → **Tokens (classic)** → Generate: scope **`read:packages` only**, expiry a year or less (note the renewal date).
2. Dokploy → Settings → **Registry** → Add: name `GHCR`, username `AbdulrahmanMasoud`, password the token, URL `ghcr.io`.
3. On the host too, for the restore drill, which runs `docker compose` there: `docker login ghcr.io -u AbdulrahmanMasoud`.

### 2. The image

GitHub → Actions → `deploy`: the run after the latest merge to `main` must be green, and its summary names the tag (`sha-<short sha>`, also `main` and `latest`). The first run happens by itself after the merge of task 021.

### 3. The Dokploy service

1. A new **Compose** service (type Docker Compose), provider GitHub, repository `AbdulrahmanMasoud/awez-eh`, branch `main`, compose path `compose.production.yaml`.
2. **Auto Deploy off**, or Trigger Type **On Tag**: a push to `main` must not redeploy before its image exists.
3. **Isolated Deployment on** (Advanced), so Dokploy connects the stack to its proxy without editing the compose file.
4. **Environment:** the variables of the next section, in the Environment tab. Dokploy writes them to `.env` beside the compose file; every container reads it.
5. **Domain:** Domains → `<api domain>` on service `web`, port `8080`, HTTPS on (Let's Encrypt). DNS must already point at the server.

### 4. Environment variables

Grouped by who reads them. Every app container gets the same file; the grouping says what breaks when a value is wrong. **Never commit any of these.**

**Compose itself and PostgreSQL**

| Name | Value |
| --- | --- |
| `IMAGE_TAG` | Unset for `latest`; `sha-<short sha>` to pin or roll back. |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The database, its role and a long random password. PostgreSQL is created with them on the first start; changing them later does not change the server. |

**Every app container (`release`, `web`, `worker`, `scheduler`)**

| Name | Value |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` (refused otherwise) |
| `APP_KEY` | `php artisan key:generate --show`, once. Changing it signs every session out and breaks encrypted values. |
| `APP_URL` | `https://<api domain>` (must be https) |
| `APP_NAME` | `عاوز إيه` |
| `APP_LOCALE` | `ar` |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT` | `pgsql`, `pgsql`, `5432` |
| `REDIS_HOST` | `redis` |
| `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER` | `redis`, `redis`, `redis` |
| `LOG_CHANNEL` | `stderr`: logs go to the container's output (Dokploy → Logs), redacted. |
| `LOG_STDERR_FORMATTER` | `Monolog\Formatter\JsonFormatter` |
| `LOG_LEVEL` | `info` |
| `SCOUT_DRIVER` | `pgtrgm` |
| `AWEZ_SIGN_IN_FAKE` | `false` (refused otherwise) |
| `AWEZ_GOOGLE_CLIENT_IDS`, `AWEZ_APPLE_CLIENT_IDS` | Later: unset while Google and Apple are off in إعدادات الدخول (refused only while the switch is on). |
| `AWEZ_PLATFORM_ACCOUNT_EMAIL` | The address of the account that owns brokered properties. |
| `AWEZ_SUPPORT_WHATSAPP` | The support number, digits with the country code. |
| `AWEZ_APP_MIN_VERSION` | The oldest app version still supported. |
| `MEDIA_DISK`, `MEDIA_PRIVATE_DISK`, `R2_*` | Unset for the server's volume; the R2 values of the list above otherwise (refused when a chosen R2 disk lacks one). |
| `SENTRY_LARAVEL_DSN`, `SENTRY_TRACES_SAMPLE_RATE` | The DSN, and `0.1` to trace one request in ten for slowness. Unset: nothing is sent. |
| `AWEZ_ALLOW_DEMO_CONTENT` | Unset (off). `true` only while loading the demo city (Demo content), then off again. |
| `AWEZ_API_DOCS` | `true` to serve the API docs at `/docs`. Unset in production unless the app's developers need them: they describe every endpoint to anyone. |

**`web`**

| Name | Value |
| --- | --- |
| `AWEZ_WEB_APP_ORIGINS` | `https://<app domain>`: the origins the API answers cross-origin. |
| `AWEZ_WEB_APP_URL` | `https://<app domain>`: where "open in the app" leads. |
| `AWEZ_WEB_REDIRECT_SHARE_PAGES` | Unset (off): the share pages are drawn here. `true` once the website draws listings itself: `/p|c|s|u/{id}` of a published listing answers a 301 to `AWEZ_WEB_APP_URL/properties/{id}` and the like; anything else still answers the 404 page. |
| `AWEZ_WHATSAPP_*` | Later: the WhatsApp values of the list above (needed only once إعدادات الدخول chooses WhatsApp). |
| `AWEZ_PHONE_VERIFICATION_DRIVER` | Unset: the panel chooses. `log` is refused. |
| `TRUSTED_PROXIES` | Unset. Docker's private networks are trusted, which is where Dokploy's Traefik is. |

**`worker`**

| Name | Value |
| --- | --- |
| `AWEZ_PUSH_DRIVER`, `FIREBASE_CREDENTIALS_BASE64` | Unset (`none`) until Firebase exists; then `fcm` and the service account. `log` is refused. |
| `AWEZ_WHATSAPP_CLIENT`, `AWEZ_WHATSAPP_PHONE_NUMBER_ID`, `AWEZ_WHATSAPP_ACCESS_TOKEN` | `cloud` and its two values, for replies. |

**`scheduler`**

| Name | Value |
| --- | --- |
| `BACKUP_S3_BUCKET`, `BACKUP_S3_ENDPOINT`, `BACKUP_S3_ACCESS_KEY_ID`, `BACKUP_S3_SECRET_ACCESS_KEY` | The backups' bucket and its own token. Unset: backups stay on the server's `backups` volume, which a lost server takes with it. |
| `BACKUP_AT`, `BACKUP_TIMEZONE`, `BACKUP_KEEP_DAILY`, `BACKUP_KEEP_WEEKLY` | Unset for 03:15 Cairo time, 14 daily and 8 weekly. |

`APP_REVISION` is not set here: the image carries its commit, and `/up` reports it.

### 5. Deploy

Dokploy → the service → **Deploy**. It pulls the image, starts PostgreSQL and Redis, runs `release`, then starts `web`, `worker` and `scheduler`.

If `release` stops with a list of sentences, each names a variable to change (`awez:check-production`): fix them in the Environment tab and deploy again. `web` refuses to serve for the same reasons, so a half-configured production never answers a resident.

### 6. The first accounts

From the `web` container's terminal (Dokploy → the service → Docker → Terminal):

```
php artisan awez:platform-account
php artisan awez:create-admin --name="<your name>" --email=<you@example.com> --role=super_admin
```

`awez:platform-account` creates the account named by `AWEZ_PLATFORM_ACCOUNT_EMAIL`, which owns the properties the platform brokers. `awez:create-admin` asks for the password; sign in at `https://<api domain>/admin`. Other roles: `moderator`, `data_entry`, `sales`.

Then **the static code**, while WhatsApp is not set up: panel → النظام → إعدادات الدخول → confirmation **كود ثابت**: type a code of 6 to 12 digits (it is never shown again: keep it in your password manager), the team's numbers (01xxxxxxxxx, one per tag), and an end at most 30 days ahead. Leave "أي رقم" off unless everyone should get in with the code: it shows a red warning for a reason. Each sign-in with it is in سجل النشاط. It switches itself off at its end; set a new one, or WhatsApp, before then.

The reference data (cities, districts, trades, categories) is already there: `release` seeds what is missing on every deploy.

### 7. Cloudflare, when the proxy is turned on

Keep the record **DNS only** until Let's Encrypt's certificate is issued. With the proxy on:

- SSL/TLS → **Full (strict)**; **Always Use HTTPS off** (Traefik already redirects, and Cloudflare's redirect breaks the certificate's renewal over HTTP).
- **The visitor's address needs nothing.** The app trusts Traefik on Docker's networks; when the address Traefik saw is one of Cloudflare's published ranges (`config/awez.php` → `http.cloudflare.ranges`, copied on 8 November 2026), the visitor is `CF-Connecting-IP`. From anywhere else that header is ignored, so it cannot be forged by calling the server directly. Review the ranges yearly against `https://www.cloudflare.com/ips-v4` and `ips-v6`.
- **Never challenge `/webhooks/` or `/api/`.** Meta's servers and the mobile apps cannot answer a challenge. Security → WAF → Custom rules: `starts_with(http.request.uri.path, "/webhooks/") or starts_with(http.request.uri.path, "/api/")` → Skip, placed first; Bot Fight Mode off on the Free plan (no rule can skip it).

### 8. Checks after the deploy

1. `curl -sI https://<api domain>/up` → `200`, and `X-Revision` is the short sha of the commit you deployed.
2. `https://<api domain>/admin` opens and you can sign in.
3. `curl -s https://<api domain>/api/v1/places/options` returns the cities.
4. Dokploy → Logs → `worker` and `scheduler`: running, no error. `scheduler` prints a line each minute a task is due.
5. Upload one photo from the app: its converted versions appear within a minute (the `media` queue).
6. `/docs` answers 404 unless `AWEZ_API_DOCS=true`.
7. From the `scheduler` container: `php artisan awez:backup-database`, then on the host `bin/restore-drill` (Backups). Do it on the first day, not after the first loss.
8. Sentry, when set: `php artisan sentry:test` from the `web` container shows an event in the project.

## Demo content

To show a lived-in app before the launch, on an empty database (no listings or places yet):

1. Environment tab: `AWEZ_ALLOW_DEMO_CONTENT=true`, deploy.
2. From the `web` container's terminal: `php artisan awez:demo:load`, and type `load demo content` when asked. It makes 30 residents, 40 craftsmen, 40 places, listings, requests, conversations and bookings, all made up, with no phone numbers and no demo admin. Every panel page shows "بيانات تجريبية" while they exist.
3. Environment tab: remove `AWEZ_ALLOW_DEMO_CONTENT`, deploy.

Demo accounts are marked (`users.is_demo`), but their listings, chats and bookings are spread across many tables: they are not removed one by one. Before the public launch the database starts afresh (next section).

## Before the public launch

Do these in order, on the day, after the last demo.

1. **The switches off.** إعدادات الدخول: confirmation **WhatsApp** (Added later, 1), Google on when its ids are set, and the static code cleared by choosing WhatsApp (or let it end). `AWEZ_PUSH_DRIVER=fcm` once Firebase exists. No yellow line is left on the panel but the ones you chose to keep.
2. **A fresh database**, when demo content was loaded (it is not cleaned row by row):
    1. Take a last backup if anything in it matters: `php artisan awez:backup-database` from the `scheduler` container.
    2. Dokploy → the service → **Stop**.
    3. On the host: `docker compose ls -a` to read the project's name, then `docker compose -p <project> down` (it removes the stopped containers, which still hold the volumes, and keeps the volumes; no compose file needed), `docker volume ls | grep <project>` and `docker volume rm <project>_pgsql <project>_redis` (the database, and the queues, cache and sessions that belonged to it). Remove `<project>_storage-app` too if photos live on the volume (demo photos only; R2 buckets are emptied in Cloudflare). Keep `<project>_backups`.
    4. Check the Environment tab: `AWEZ_ALLOW_DEMO_CONTENT` is gone.
    5. Dokploy → **Deploy**. PostgreSQL starts empty; `release` migrates, seeds the reference data and creates إعدادات الدخول from the environment's values.
    6. The first accounts again (step 6): `awez:platform-account`, `awez:create-admin`, and the confirmation method in إعدادات الدخول.
    7. The checks after the deploy (step 8), and the panel's yellow line gone or showing only what you chose.
3. **A backup and the drill** on the fresh database (Backups).

## Every later deploy

1. Merge to `main`. `ci` runs, then `deploy` builds and pushes `sha-<short sha>`, `main` and `latest`. The run's summary says "Nothing was deployed".
2. Read the merge's report for migrations and anything to do by hand.
3. Dokploy → the service → **Deploy**.
4. `curl -sI https://<api domain>/up`: `X-Revision` is the new commit.

Migrations run in `release` before the new containers start. They are written to work while the old code still runs for those seconds (add first, remove a release later).

## Rollback

1. Environment tab: `IMAGE_TAG=sha-<the last good short sha>` (GitHub → Actions → `deploy` lists them; `/up` reported it before).
2. Deploy.
3. When the fix is merged and built, remove `IMAGE_TAG` and deploy again.

A rollback does not undo migrations. If the bad release migrated, the old code must still work on the new schema (it does when migrations only add); otherwise roll forward with a fix. Restoring a backup is the last resort and loses everything since it was taken.

## Backups

**What is taken.** Every night at 03:15 Cairo time the scheduler runs `awez:backup-database`: `pg_dump` in the custom format from one snapshot, a manifest beside it (the commit, every table and its row count, the dump's size and SHA-256), both uploaded to the `backups` disk as `database/<date>-<time>.dump` and `.json`. The newest backup of each of the last 14 days and of the last 8 weeks is kept; the rest are deleted.

**Where.** R2 when `BACKUP_S3_BUCKET` is set; the server's `backups` volume until then, and the command says so each night as a warning. A backup on the same disk as the database survives a bad migration, not a lost server: create the bucket before real residents arrive.

**Photos** are not in the dump. On R2 they are R2's; on the server's `storage-app` volume, back that volume up with the server's own snapshots.

**The restore drill.** On the host, from Dokploy's copy of the repository (the directory of `compose.production.yaml`):

```
bin/restore-drill
```

It starts a throwaway PostgreSQL, downloads the latest backup, checks its SHA-256, restores it, compares every table's rows with the manifest, prints the result and removes the throwaway database. Exit code 0 means every table matched. Run it after the first backup and once a month.

**Restoring into production** (the database is lost or wrong). It replaces everything: be sure.

1. Stop what writes: Dokploy → stop `web`, `worker`, `scheduler`.
2. Put the dump in reach of the `pgsql` container (download it from R2, or copy it from the `backups` volume).
3. Recreate the database and restore, as the app's role:
    ```
    docker compose exec pgsql dropdb -U "$DB_USERNAME" "$DB_DATABASE"
    docker compose exec pgsql createdb -U "$DB_USERNAME" "$DB_DATABASE"
    docker compose exec -T pgsql pg_restore -U "$DB_USERNAME" -d "$DB_DATABASE" --no-owner --exit-on-error < <file>.dump
    ```
4. Deploy. `release` migrates what the dump lacks and runs `awez:tune-database`.

**Why `awez:tune-database` exists.** A migration raises the planner cost of pg_trgm's `strict_word_similarity_op` so search uses its index. The function belongs to the extension, and `pg_dump` does not carry changes to an extension's functions: a restored database would search slowly without saying why. `release` re-applies the cost on every deploy; it is safe to repeat.

**The database role.** The app's role is the PostgreSQL container's own superuser (`DB_USERNAME`), so it owns `postgis` and `pg_trgm`, which its first migration creates, and can alter their functions. Nothing else connects to that PostgreSQL, and it has no host port. On a managed PostgreSQL instead, create both extensions and run `awez:tune-database` as a role that owns them.

## Errors and slow requests (Sentry)

On when `SENTRY_LARAVEL_DSN` is set. Each event carries the release (the image's commit) and the environment. Before anything leaves the server: request bodies and cookies are dropped, the user is reduced to an id, and tokens, codes, phone numbers and emails are masked in messages, breadcrumbs and query text (`App\Support\Logging\ScrubSentryEvent`; SQL bindings are never sent). `SENTRY_TRACES_SAMPLE_RATE=0.1` traces one request in ten; `/up` is never traced.

## API docs

`deploy.yml` generates the Scribe docs before the build (they need the development packages and a migrated database, which the image has not) and copies them into the image. They are served read-only at `/docs`, `/docs.openapi` and `/docs.postman` only while `AWEZ_API_DOCS=true`; otherwise those answer 404. Locally and in `.env.example` it is on.

## When something is wrong

| What you see | Where to look |
| --- | --- |
| The deploy stops at `release` | Its log: the sentences of `awez:check-production`, or the failing migration. The old containers are still serving. |
| `web` restarts in a loop | The same check, at boot: Dokploy → Logs → `web`. |
| Photos stay unconverted, notifications do not arrive | `worker`'s log; `php artisan queue:failed` from any app container. |
| Nothing scheduled happens (requests never expire, no backup) | `scheduler`'s log; `php artisan schedule:list`. |
| Uploads fail above a few megabytes | Cloudflare's own limit (100 MB on Free) and the proxy's; nginx and PHP accept 160 MB a request, 52 MB a file. |
| Every visitor has the same address in logs and limits | The proxy's address is not trusted: `TRUSTED_PROXIES`, and Cloudflare's ranges (step 7). |
| Search became slow after a restore | `php artisan awez:tune-database`. |

## Running it locally

The same stack on a laptop, with the image built from the checkout and `web` on a host port. It needs a `.env.production` (git-ignored) with fake values: copy the names from Environment variables, with `APP_ENV_FILE=.env.production`, `APP_URL=https://localhost` and any `DB_*`; the minimum needs no client id, WhatsApp value or Firebase JSON. Never real keys. The panel cannot be used from a browser this way (production sends it to `https://localhost`); the API answers plain http on port 8088.

```
docker compose -p awez-prod --env-file .env.production -f compose.production.yaml -f compose.production.build.yaml up -d --build
curl -sI -H 'X-Forwarded-Proto: https' http://localhost:8088/up
docker compose -p awez-prod --env-file .env.production -f compose.production.yaml -f compose.production.build.yaml down -v
```

The drill against it: `COMPOSE_FILE=compose.production.yaml:compose.production.build.yaml COMPOSE_PROJECT_NAME=awez-prod bin/restore-drill`, after `docker compose … exec scheduler php artisan awez:backup-database`.
