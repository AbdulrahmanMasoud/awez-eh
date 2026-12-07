# Task 021: Production, prepared

- **Branch:** `task/021-production`. **Depends on:** task 020. **Step:** 4.4 (expand it first).
- **This task deploys nothing.** No server, DNS, Dokploy or real account is touched. It ends with everything ready and `docs/DEPLOY.md` for the owner.

## Why

The owner runs SellBubble on a VPS with Dokploy, images built by GitHub Actions to GHCR. Awez Eh follows the same path, so the owner knows every step.

## 1. The image and the stack

- `Dockerfile`: PHP 8.5 with `pdo_pgsql`, `redis`, `imagick` (with JPEG, PNG, WebP), `exif`, `intl`, `pcntl`, opcache; production Composer install (no dev packages: PR #10's Scribe guard is the precedent); the theme built in a Node stage; runs as a non-root user; `/up` as the health check reporting the git revision (`X-Revision`).
- `compose.production.yaml`: `app`, `worker` (`default,media,notifications`), `scheduler`, PostgreSQL 18 with PostGIS (UTF-8 locale, not `C`: pg_trgm needs it, run report 008–013), Redis; volumes; no host ports but the proxy's.
- Production checks at boot (some exist): `APP_DEBUG` off, no `log` push or phone driver, no fake sign-in, HTTPS, `TrustProxies` for Dokploy's proxy (task 002's follow-up: per-IP limits and `X-Request-Id`), logs to `stderr` (redacted).
- The database role owns the `pg_trgm` extension (task 012's cost migration needs it); `docs/DEPLOY.md` says how.

## 2. CI and deploy

- `.github/workflows/deploy.yml`: after `ci` passes on `main`, build and push the image to GHCR tagged with the commit. **Deploying stays manual** (the owner presses deploy in Dokploy) until the owner decides otherwise; record.
- A `docs/DEPLOY.md` runbook: first deploy step by step (GHCR access, Dokploy project and services, environment names grouped by service, domain and TLS through the proxy, `migrate --force`, `db:seed --class=ReferenceDataSeeder --force`, `awez:platform-account`, `awez:create-admin`, `storage` or R2), every later deploy, rollback to the previous image, and checks after each deploy.

## 3. Backups and errors

- A daily `pg_dump` (custom format) of the database to R2 with 14 daily and 8 weekly kept, as a scheduled command or a small container; private media are already on R2. **A restore drill** script that restores the latest dump into a throwaway database and counts rows; run it locally against the dev database's dump in the report.
- **Sentry** (`sentry/sentry-laravel`; the build plan names Sentry, so approved): errors and slow requests, with personal data scrubbed (phone numbers, tokens, codes, emails), the release set to the commit. Off when no DSN is set.

## 4. Published API docs

Scribe's docs built in CI and served read-only at `/docs` in production behind a setting (on for the app developer, off by default); record.

## Acceptance

- `sail composer check` green; the image builds locally (`docker build`) and the stack starts with `compose.production.yaml` on the laptop against throwaway volumes: `/up` 200 with the revision, a queued conversion processed by the worker, the scheduler running.
- The restore drill's output in the report.
- `docs/DEPLOY.md` complete enough that the owner can deploy without asking.
