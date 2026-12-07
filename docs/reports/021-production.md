# Report 021: Production prepared

- PR: #34 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/34). CI: see the PR.
- Branch: task/021-production. Step 4.4 of `docs/BUILD_PLAN.md`.

Nothing was stopped. **Nothing was deployed**: no server, DNS, Dokploy, GHCR push, R2, Firebase, Meta or Sentry account was touched, and no real key was used. The task's output is the image, the compose file, the workflow and `docs/DEPLOY.md`, proven on the laptop with fake values. One package was added, `sentry/sentry-laravel` (named by the brief). No migration.

## What changed

- **The image** (`Dockerfile`, `docker/`): Ubuntu 24.04 with PHP 8.5 (FPM, pdo_pgsql, redis, imagick, exif, intl, pcntl, opcache, bcmath), nginx, supervisor and PostgreSQL 18's client; Composer without development packages; the theme built in a Node stage; runs as `www-data` on port 8080. The build fails if an extension or Imagick's JPEG, PNG or WebP support is missing. 574 MB on the laptop (arm64); about 2 minutes to build with warm base layers.
- **`docker/start`**: the one entry of every container. `release` (settings' check, `migrate --force`, the reference data, `awez:tune-database`), `web`, `worker` (`default,notifications,media`), `scheduler`.
- **`compose.production.yaml`**: `release`, `web`, `worker`, `scheduler`, PostgreSQL 18 + PostGIS with a UTF-8 locale, Redis with an append-only file, four volumes, no host port, and the drill's two services behind a profile. `compose.production.build.yaml` builds the image locally instead of pulling it.
- **Production refuses to start** on an unsafe or missing setting (`ProductionChecks`, `awez:check-production`, and the web app's boot): `APP_KEY`, `APP_DEBUG`, a non-https `APP_URL`, the fake sign-in, the `log` phone and push drivers, `fcm` without its service account, WhatsApp confirmation without its three values, no sign-in client id, an R2 disk without its values. Each sentence names the variable.
- **Proxies**: `TrustConfiguredProxies` trusts Docker's private networks (`TRUSTED_PROXIES`) and believes `CF-Connecting-IP` only from Cloudflare's ranges.
- **`/up`** is our own route: 200, `X-Revision` with the image's commit, never cached, no database.
- **Logs** to stderr as JSON in production, redacted as before.
- **`deploy.yml`**: after `ci` succeeds on a push to `main`, generates the API docs, builds for `linux/amd64` and pushes `sha-<short sha>`, `main` and `latest` to GHCR. It deploys nothing.
- **Backups** (`App\Domains\Operations`): `awez:backup-database` nightly at 03:15 Cairo time (production only): `pg_dump` custom format from one exported snapshot, a manifest with every table's row count from the same snapshot, size and SHA-256; 14 daily and 8 weekly kept; on R2 when `BACKUP_S3_*` is set, on the `backups` volume otherwise, with a nightly warning. `awez:restore-drill` and `bin/restore-drill` restore the latest backup into a throwaway PostgreSQL and compare every table with the manifest.
- **`awez:tune-database`**: re-applies the planner cost of pg_trgm's operators, which a restored dump loses (found by the drill, below).
- **Sentry**: off without a DSN; release = the commit; bodies and cookies never sent, the user an id only, everything else through `ScrubSentryEvent`.
- **API docs**: Scribe's own routes are off; `/docs`, `/docs.openapi` and `/docs.postman` are served by one controller while `AWEZ_API_DOCS=true` and answer 404 otherwise.
- **`docs/DEPLOY.md`**: the runbook.

## Decisions for the owner

All in DECISIONS 164, marked **Review**:

1. Deploying is a button in Dokploy, never CI.
2. One worker process for the three queues, in the order `default,notifications,media`.
3. Production refuses to start without Firebase and the WhatsApp values (no soft launch without push unless the push check is relaxed).
4. The app's database role is the PostgreSQL container's superuser.
5. Backups: nightly, 14 daily and 8 weekly, on the server's volume until an R2 bucket exists.
6. `/up` does not check the database.
7. The API docs are off in production unless `AWEZ_API_DOCS=true`.
8. A new domain, `Operations`, for the backup and the drill.
9. Upload limits of 52 MB a file and 160 MB a request at nginx and PHP.

## The owner's steps

`docs/DEPLOY.md` has every step and every environment name, in order. In short, what must exist before the first deploy:

| What to create | Environment names |
| --- | --- |
| A server with Dokploy (x86-64), and a GitHub token with `read:packages` for it | (Dokploy's Registry) |
| The API's and the PWA's domains | `APP_URL`, `AWEZ_WEB_APP_URL`, `AWEZ_WEB_APP_ORIGINS` |
| An app key and a database password | `APP_KEY`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Google (and later Apple) client ids | `AWEZ_GOOGLE_CLIENT_IDS`, `AWEZ_APPLE_CLIENT_IDS` |
| A Firebase project's service account | `AWEZ_PUSH_DRIVER=fcm`, `FIREBASE_CREDENTIALS_BASE64` |
| A Meta app with a WhatsApp number | `AWEZ_PHONE_VERIFICATION_DRIVER=whatsapp_inbound`, `AWEZ_WHATSAPP_NUMBER`, `AWEZ_WHATSAPP_APP_SECRET`, `AWEZ_WHATSAPP_VERIFY_TOKEN`, `AWEZ_WHATSAPP_CLIENT=cloud`, `AWEZ_WHATSAPP_PHONE_NUMBER_ID`, `AWEZ_WHATSAPP_ACCESS_TOKEN` |
| R2: a public and a private bucket, one token (optional at first) | `MEDIA_DISK=r2`, `MEDIA_PRIVATE_DISK=r2_private`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_ENDPOINT`, `R2_BUCKET`, `R2_PRIVATE_BUCKET`, `R2_PUBLIC_URL` |
| R2: a bucket for backups with its own token | `BACKUP_S3_BUCKET`, `BACKUP_S3_ENDPOINT`, `BACKUP_S3_ACCESS_KEY_ID`, `BACKUP_S3_SECRET_ACCESS_KEY` |
| A Sentry project (optional) | `SENTRY_LARAVEL_DSN`, `SENTRY_TRACES_SAMPLE_RATE` |
| Fixed values | `APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=stderr`, `LOG_STDERR_FORMATTER=Monolog\Formatter\JsonFormatter`, `DB_HOST=pgsql`, `REDIS_HOST=redis`, `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `AWEZ_SIGN_IN_FAKE=false` |

Then: Deploy in Dokploy, `awez:platform-account`, `awez:create-admin`, and the checks of DEPLOY.md step 8.

## Verification

- `sail composer check` equivalents in the worktree: Pint and Rector clean, PHPStan (max) 0 errors, Pest 3,517 passed (19,816 assertions), `composer docs` generated the docs and copied `openapi.yaml` and `collection.json` to `resources/api-docs`. CI runs the same gate on the PR.
- Migrations: none in this task.

### The image and the stack on the laptop

`docker compose -p awez-prod --env-file .env.production -f compose.production.yaml -f compose.production.build.yaml up -d --build`, with a git-ignored `.env.production` of fake values and throwaway volumes (removed afterwards with `down -v`). 1 min 45 s from nothing to all services up, the build included.

```
SERVICE     STATUS
pgsql       Up 46 seconds (healthy)
redis       Up 46 seconds (healthy)
release     Exited (0) 27 seconds ago
scheduler   Up 27 seconds
web         Up 27 seconds (healthy)
worker      Up 27 seconds
```

`release` ran every migration on an empty PostgreSQL 18, the reference data, and `The trigram word operators are priced at 100.`

`/up`:

```
$ curl -sI http://localhost:8088/up
HTTP/1.1 200 OK
Server: nginx
Content-Type: text/plain; charset=UTF-8
Cache-Control: no-store, private
X-Revision: 4ca3982
X-Request-Id: a9f46d10-7d52-4dfb-b247-1390c7145c44
```

`/docs` answered 404 (`AWEZ_API_DOCS=false`); with `AWEZ_API_DOCS=true` the routes `docs` and `docs.{format}` are registered. `/api/v1/places/options` returned the seeded categories. Inside `web`: user `www-data`, no Pest, PHPUnit, Larastan or Scribe in `vendor`, opcache on, Imagick with JPEG, PNG, WebP and HEIC, `pg_dump` 18.7, PHP 8.5.13.

**A queued conversion processed by the worker.** A 1600×1200 JPEG stored through `StoreUpload` from the `web` container:

```
media 01a252a2-0f3f-781c-a4a7-4b352080101c on disk local conversions now: []
jobs waiting on media queue: 1
... ten seconds later
{"large":true,"thumb":true} waiting=0

worker-1  | 2026-12-07 22:31:23 Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob  RUNNING
worker-1  | 2026-12-07 22:31:23 Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob  199.56ms DONE

storage/app/private/01a252a2-…/photo.jpg                           23029
storage/app/public/01a252a2-…/conversions/photo-large.webp         3484
storage/app/public/01a252a2-…/conversions/photo-thumb.webp          386
```

**The scheduler running**, and its job reaching the worker:

```
scheduler-1  | 2026-12-07 22:31:00 Running [App\Domains\Bookings\Jobs\SweepUrgent]  13.59ms DONE
worker-1     | 2026-12-07 22:31:01 App\Domains\Bookings\Jobs\SweepUrgent .... 108.37ms DONE
```

**Refused settings** (`awez:check-production` with five values broken, exit 1):

```
ERROR  Production cannot start with these settings:
⇂ APP_DEBUG is on: it shows errors, queries and settings to visitors. Set APP_DEBUG=false
⇂ APP_URL is not an https:// address: share links, the sitemap and photos are built on it
⇂ AWEZ_SIGN_IN_FAKE is on: anyone could sign in as anyone. Set AWEZ_SIGN_IN_FAKE=false
⇂ AWEZ_PUSH_DRIVER is log: no notification would reach a phone. Set it to fcm, with the Firebase service account
⇂ AWEZ_PHONE_VERIFICATION_DRIVER is whatsapp_inbound, and AWEZ_WHATSAPP_NUMBER is missing
```

The `web` container started with `APP_DEBUG=true` printed the same error and exited before nginx started.

Memory at rest: web 123 MB, worker 114 MB, scheduler 82 MB, PostgreSQL 97 MB, Redis 7 MB.

### The restore drill

**In the stack**, with `bin/restore-drill` (`COMPOSE_PROJECT_NAME=awez-prod`), after `awez:backup-database` in the scheduler:

```
{"message":"Database backup taken.","context":{"backup":"20261207-223140","bytes":234904,"tables":62,"rows":412,"deleted":[]},"level_name":"INFO",…}
{"message":"The database backup is kept on this server only: set BACKUP_S3_* so it survives the server (docs/DEPLOY.md, Backups).","level_name":"WARNING",…}

Drilling the stack awez-prod.
  Backup ..... database/20261207-223140.dump (taken 2026-12-07T22:31:40+00:00)
  Size .............................................................. 229.4 KB
  Restored in .......................................................... 2.8 s
  Tables in the manifest .................................................. 62
  Rows in the manifest ................................................... 412
   INFO  Every table was restored with the rows its manifest counts.
The drill took 14 s, starting the throwaway PostgreSQL included.
```

**Against the dev database's dump** (the brief's drill). The production image ran `awez:backup-database` against the main checkout's dev database, which only reads it (a read-only repeatable-read transaction and `pg_dump`), then `awez:restore-drill` into a throwaway PostgreSQL container that was removed afterwards. The dev database was not written to.

```
--- backup of the dev database (read-only)
  Backup ....................................... database/20261207-223240.dump
  Size .............................................................. 293.6 KB
  Tables .................................................................. 62
  Rows ................................................................. 2,191
  SHA-256 ... 714d733379dd7bc8273f2cdce794b85350cbff300dbf2ee33d3f3bae49680e31
real	0m2.681s
--- drill
  Backup ..... database/20261207-223240.dump (taken 2026-12-07T22:32:40+00:00)
  Size .............................................................. 293.6 KB
  Restored in .......................................................... 2.7 s
  Tables in the manifest .................................................. 62
  Rows in the manifest ................................................. 2,191
   INFO  Every table was restored with the rows its manifest counts.
real	0m3.816s
drill exit=0
```

In the restored database: 30 properties, 72 users, the extensions `pg_trgm` and `postgis`. **What the drill found:** the cost of `strict_word_similarity_op` and its commutator is 1 in the restored database and 100 in the dev database. `pg_dump` does not carry a change to an extension's function, so search would have lost its index plan after a real restore. `awez:tune-database`, run by `release` on every deploy, puts it back.

## Not done and follow-ups

- Nothing ran on a real server, and the workflow has not pushed an image yet: its first run is after this merge. The image was built on arm64 here; CI builds amd64.
- The Scribe files were not in the locally built image (they are generated by the workflow, which fails if they are missing); `/docs` was checked by its routes and by feature tests, not by opening the page from the image.
- Backups stay on the server until the R2 bucket exists. No alert when a backup fails beyond the log and Sentry. Photos on the server's volume are not backed up by the app.
- No staging environment, no uptime monitor, no Horizon, no least-privilege database roles (DECISIONS 164).
- Sentry was tested with the SDK's fake transport only; no event has reached a real project.

## Found after the merge

`/docs` answered 500 once the real page existed: Scribe's generated page links to its two files by the route names `scribe.openapi` and `scribe.postman`, and the routes here were named otherwise. The feature test used a stand-in page without those links, and the locally built image had no generated page. Fixed in #35 (the routes carry Scribe's names; the test's page links as the real one does), and checked against the real generated page: `/docs`, `/docs.openapi` and `/docs.postman` answer 200, `/docs.other` 404.

## Deploy notes

- New environment names: `TRUSTED_PROXIES`, `AWEZ_API_DOCS`, `SENTRY_LARAVEL_DSN`, `SENTRY_TRACES_SAMPLE_RATE`, `BACKUP_S3_*`, `BACKUP_AT`, `BACKUP_TIMEZONE`, `BACKUP_KEEP_DAILY`, `BACKUP_KEEP_WEEKLY`, `RESTORE_DB_*`, `APP_REVISION` (set by the image), `IMAGE_TAG` (compose).
- Local development: `sail composer install` (Sentry). `/docs` now needs `AWEZ_API_DOCS=true` in `.env` (it is in `.env.example`) after `sail composer docs`.
