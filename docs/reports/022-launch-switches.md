# Report 022: Launch switches

- PR: #44 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/44). CI: see the PR.
- Branch: task/022-launch-switches. Step 4.5 of `docs/BUILD_PLAN.md`. The app's side is the app repository's task 009.

Nothing was stopped. **Nothing was deployed**: no server, DNS, Dokploy, Meta, Google, Firebase, R2 or Sentry account was touched, and no real key was used. One package change: `fakerphp/faker` moved from `require-dev` to `require` at the same version (the demo city's factories need it in the image; DECISIONS 167). One migration (`2026_12_15_100000_add_phone_sign_in`) and one settings migration (`2026_12_15_100100_create_sign_in_settings`), both run on `testing` and on the production-like stack below.

## What changed

- **Phone sign-in** (`POST auth/phone/start`, `POST auth/phone/verify`, `GET auth/phone/challenges/{id}`): a number with an account or not; the answer says what the app does next (`code` with its `length`, or `whatsapp` with a `link` and a `challenge_id`). It reuses `phone_verifications` with `purpose = sign_in`, the same limits, attempts and expiry as confirming a number. Verify finds the account with that confirmed number or creates one; a suspended or deleted account is refused; the token is issued per device as for Google (201 for a new account).
- **WhatsApp sign-in**: the code must come from the number given at start (`sender_mismatch` otherwise); the challenge answers 202 while waiting and the token once.
- **The `static_code` driver**: a code the owner types in the panel (6 to 12 digits), hashed, never shown again, never logged. An allow-list of numbers by default; "any number" only when chosen, with a red warning. An end at most 30 days ahead; `EndStaticCode` (every five minutes, unique, idempotent) clears it once the end passes, and the code is refused from its end even before the job runs. Each use is an `access` entry in سجل النشاط.
- **إعدادات الدخول** (`SignInSettingsPage`, `View:SignInSettingsPage`): Google, Apple and phone on or off, at least one on; how numbers are confirmed (WhatsApp or the static code); the code, its numbers and its end. Saving refuses what `awez:check-production` would refuse (Google on without `AWEZ_GOOGLE_CLIENT_IDS`, WhatsApp without its values), so the settings cannot lock production out. Changes are logged with the code hashed out.
- **`app/config`** answers `sign_in` (`google`, `apple`, `phone`) and `push`. A disabled method answers `sign_in_method_disabled`.
- **Push `none`**: notifications are written, nothing is sent, `app/config` says `push: false`. The default outside local and testing.
- **`awez:check-production`** (`ProductionChecks`, `LaunchSwitches`) reads the settings: Google's ids only while Google is on, WhatsApp's values only while WhatsApp is chosen, Firebase only for `fcm`. `log` stays refused.
- **A banner on every panel page** while a temporary switch is on: the static code with its end in Cairo time, push off, Google off, demo accounts present.
- **Demo content in production**: `awez:demo:load` needs `AWEZ_ALLOW_DEMO_CONTENT=true` and the typed confirmation "load demo content", refuses a database with listings or places, never makes the demo admin, marks its accounts `is_demo`, and removes the made-up phone numbers.
- **The default name of a new account** read "مستخدم أوز إيه" since task 005; phone sign-in gives it to every new account, so it is now "مستخدم عاوز إيه", the brand's spelling (and the demo staff "فريق عاوز إيه"). Found in the website's real run.
- **Docs**: `docs/DEPLOY.md` ("The minimum now", "Added later, in this order", "Demo content", "Before the public launch", its fresh-database step corrected by a rehearsal), `docs/ARCHITECTURE.md`, `CLAUDE.md`, ADR 0010, DECISIONS 167, `.env.example`.

## Decisions for the owner

All in DECISIONS 167, marked **Review**: the minimum production; switches in the settings table with first values from the environment; the driver variable as a development override; the static code's rules; phone sign-in reusing `phone_verifications`; WhatsApp sign-in bound to the starting number; push `none` as the default; the banner; demo content behind a flag and a typed confirmation, and faker in `require`.

## The owner's steps

`docs/DEPLOY.md`, "The minimum now": deploy without Google, Meta or Firebase; set the static code and its numbers in إعدادات الدخول; check. "Added later, in this order": Meta WhatsApp, Google/Apple, Firebase, R2, Sentry. "Before the public launch": switches off, a fresh database.

## Verification

- Gate (`composer check` in the worktree's container): Pint and Rector clean, PHPStan (max) no errors, Pest **3,624 passed** (20,460 assertions). Tests were written first for each part: `PhoneSignInTest`, `StaticCodeTest`, `WhatsappSignInTest`, `SignInSettingsPageTest`, `LaunchBannerTest`, `LaunchSwitchesCheckTest`, `DemoLoadCommandTest`, and changes to `AppConfigTest`, `PushTest`, `ProductionChecksTest`, `ProductionStartTest`, `SignInTest`, `SeedersTest`.
- Migrations: run on `testing` (`APP_ENV=testing DB_DATABASE=testing`) and by the production stack's `release`.

### The real run, `APP_ENV=production`

The image built from this branch, `docker compose -p awez-prod --env-file .env.production -f compose.production.yaml -f compose.production.build.yaml`, with a git-ignored `.env.production` of fake values: no Google ids, no Meta, no Firebase, `AWEZ_PUSH_DRIVER` unset, the phone driver unset.

- `awez:check-production` with a static code, one allow-listed number and an end set in the settings: `Production settings: nothing to fix.`
- `GET /api/v1/app/config`: `sign_in` `{google: false, apple: false, phone: true}`, `push: false`, `phone_confirmation: code`.
- The allow-listed number: `auth/phone/start` 201 (`method: code`); a wrong code 422 `verification_code_invalid` with `attempts_left: 4`; the static code 201 and a token the first time (a new account), 200 afterwards.
- A number outside the list: `auth/phone/start` 403 `phone_not_allowed`.
- `POST auth/google`: 403 `sign_in_method_disabled`.
- The containers' logs: neither the whole number nor the code appears (`grep -c` 0 for both). That the settings log writes the code as "set" is proven by `SignInSettingsPageTest`.
- Saving Google on without its ids (`UpdateSignInSettings` in the production container): refused, naming `AWEZ_GOOGLE_CLIENT_IDS`.
- The banner (`LaunchBanner::render` in the production container): the static code with its end in Cairo time, push off, Google off; and the demo accounts once loaded.
- `awez:demo:load` with `AWEZ_ALLOW_DEMO_CONTENT=true` and the typed sentence: loaded; 71 accounts marked `is_demo`, none with a phone number left; a second run refused ("already has listings or places"). The refusals without the flag or the sentence are proven by `DemoLoadCommandTest`.
- The website's sign-in through this stack (the app's production build): the allow-listed number signs in with the static code at 390 and 1280 px, a number outside the list is refused, no push card or device row, Google never asked for; details and screenshots in the app's task 009 report.
- **"Before the public launch", step 2, rehearsed on this stack** after the demo load: `awez:backup-database` from `scheduler` (62 tables, 2,260 rows); stop; `docker volume rm` refused while the stopped containers still held the volumes, so the step now says `docker compose -p <project> down` first (run from another directory, with no compose file: it worked); the volumes removed, `AWEZ_ALLOW_DEMO_CONTENT` taken out, the stack started: `release` migrated and seeded the reference data, `awez:check-production` "nothing to fix", 0 accounts, `app/config` the minimum again, `awez:platform-account` made its one account. `awez:create-admin` asks for a password and was left to the owner.

**Not done in a browser:** the panel pages themselves (the banner and إعدادات الدخول's refusal) were checked through the same code in the production container and by the Livewire tests (`SignInSettingsPageTest`, `LaunchBannerTest`), not by signing in to the panel on the production-like stack: signing in there needs the admin password the stack generated, which was not read.
