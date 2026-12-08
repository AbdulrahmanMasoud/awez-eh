# Task 022: Launch switches (deploy before every account exists)

- **Branch:** `task/022-launch-switches`. **Depends on:** the last merged task. **Step:** 4.5, new: "Launch switches: sign-in and confirmation that work before Google, WhatsApp and Firebase are set up". Add it to `docs/BUILD_PLAN.md`.
- **Then, in `../awez-eh-app`, its task 009** (section 6), under that repository's rules. One run, both repositories, in this order.
- The owner authorizes squash-merging both PRs once CI is green, as in the last runs.

## Why

The owner deploys now to show the app to the people working with him, before Google's client, Meta's WhatsApp number and Firebase exist. Today production refuses to start without them (`awez:check-production`). Instead of a separate staging mode, the real production gets **switches a super admin turns on and off in the panel**, each one visibly temporary.

## 1. Signing in with a phone number

A second sign-in method, also what the approved design shows (a phone form):

- `POST /api/v1/auth/phone/start` `{ phone }` and `POST /api/v1/auth/phone/verify` `{ phone, code, device_name }`: finds the account whose confirmed phone is that number, or creates one with the phone already confirmed; issues a token per device as Google's sign-in does (task 005). Same rate limits as phone confirmation, plus per IP.
- It goes through the existing `PhoneVerifier` (task 005), so it works with every driver:
    - `whatsapp_inbound` (task 019): `start` answers the WhatsApp link and a challenge id; `GET /api/v1/auth/phone/challenges/{id}` is polled and answers the token once the code arrived (single use, expires with the challenge);
    - the new `static_code` driver below.
- An account found by phone that also has Google linked signs in either way. A suspended or deleted account cannot.

## 2. The `static_code` driver (until WhatsApp is set up)

- The resident types a fixed code the owner sets, instead of one sent to them. **While it is on, anyone who knows the code can sign in as any number it allows**, so:
    - the code is set in the panel (at least 6 digits, stored hashed, never shown again or logged);
    - **an allow-list of numbers** (the owner's team) is the default; "any number" must be chosen explicitly and shows a red warning;
    - it **turns itself off** at an end date the owner sets (at most 30 days ahead), by a scheduled idempotent job;
    - every sign-in through it is in the activity log.
- It is allowed in production (unlike `log`), only through these settings.

## 3. Settings: إعدادات الدخول (super admins)

A settings class and page under النظام:

- Google sign-in on or off; Apple on or off; phone sign-in on or off. At least one must stay on.
- Phone confirmation method: `whatsapp_inbound` or `static_code` (with its code, allow-list and end date).
- Every change logged with before and after (never the code).
- `GET /api/v1/app/config` gives the app the sign-in methods on and the confirmation method; `POST /auth/google` answers a domain error `sign_in_method_disabled` when Google is off.

## 4. Push before Firebase

- A `none` push driver: notifications are still written to the database (the app's notifications screen works); nothing is sent. Allowed in production. `log` stays refused.

## 5. `awez:check-production` and the dashboard

- The check follows the settings: Google client ids are required only while Google sign-in is on; WhatsApp values only while the confirmation method is `whatsapp_inbound`; Firebase only while the push driver is `fcm`.
- **A banner at the top of every panel page** while any temporary switch is on: "الدخول بكود ثابت شغال لحد …", "الإشعارات متوقفة (مفيش Firebase)", "الدخول بجوجل متوقف". So nobody forgets them before the public launch.

## 6. Demo content on the server (optional, explicit)

- `php artisan awez:demo:load` loads the demo city (task 003 onward) in production **only** with `AWEZ_ALLOW_DEMO_CONTENT=true` and a typed confirmation, and adds a banner "بيانات تجريبية" to the panel while demo accounts exist.
- `docs/DEPLOY.md` gains "Before the public launch": turn the switches off, and **start from a fresh database** (the demo's leads and booking events are append-only and cannot be deleted row by row): remove the `pgsql` volume and deploy again, then create the admin and platform accounts. Write the exact steps.

## 7. In `awez-eh-app`, task 009

- The sign-in screen shows the methods `GET /app/config` turns on: **the phone form of the approved design** (number, then the code; or the WhatsApp button and waiting, polling the challenge) and/or the Google button. Through the site's own route handlers, the token in the httpOnly cookie, as for Google.
- Phone confirmation in the account follows the confirmation method the config gives.
- Push: when the server says push is off, the app does not ask for notification permission.
- Update `docs/DEPLOY.md` there: what may stay unset for a first deploy (Google client id, Firebase, Sentry).

## Acceptance

- Both repositories: checks green, tests first; in the backend, the static code's allow-list, expiry and logging, the settings' "at least one method", the check following the settings, and phone sign-in with each driver (WhatsApp with signed fixtures).
- Real run: a production-like boot (`APP_ENV=production`) with only the static code and push `none`, no Google ids, no WhatsApp, no Firebase: `awez:check-production` passes; a phone in the allow-list signs in on the website with the code, one outside it is refused; the banner shows; turning Google on without ids is refused by the settings page.
- Both `DEPLOY.md` files list, in order, the minimum to deploy now and what to add later.
