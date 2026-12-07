# Decisions log

Decisions taken while executing `docs/BUILD_PLAN.md`: what was chosen and why, so it can be reviewed and reversed. Architecture decisions also get an ADR in `docs/adr/`. Entries marked **Review** need the owner's eyes.

## Before step 1.1

1. **Laravel, PostgreSQL 18 with PostGIS and pg_trgm, Redis, Filament** (owner's choice, ADR 0001). Supabase, Node.js and Go were weighed.
2. **No tenants, no RLS** (ADR 0002): ownership by Policies.
3. **Sign-in with Google and Apple, Sanctum tokens** (ADR 0003).
4. **Push notifications through Firebase Cloud Messaging** (owner's choice), using `laravel-notification-channels/fcm`.
5. **Search through Scout on the database driver first**, Meilisearch later by configuration.
6. **Horizon, Meilisearch and Octane are not installed at first**; they join when measured need appears (BUILD_PLAN Phase 6).
7. **No paid SMS and no Google Maps at first** (owner's choice): sign-in with Google and Apple, phone numbers confirmed by a code the resident sends on WhatsApp, a `log` driver while building (ADR 0003); maps on OpenStreetMap through MapLibre and OpenFreeMap (ADR 0005).
8. **Same working agreement as SellBubble**: briefs in `docs/tasks`, reports in `docs/reports`, a worktree and a PR per task, the owner merges.

## Step 1.1 (task 001)

9. **UUID v7 primary keys from the first migration.** `users.id` is a `uuid` filled by `HasUuids` (time-ordered v7 in Laravel 13). `sessions.user_id` is a UUID foreign key that cascades on delete, and Sanctum's `personal_access_tokens.tokenable` uses `uuidMorphs`. Framework tables (`jobs`, `failed_jobs`, the token's own id) keep Laravel's integer ids.
10. **`postgis/postgis:18-3.7`** (PostgreSQL 18.7, PostGIS 3.7), the newest official tag for PostgreSQL 18. **Review:** it is published for amd64 only, so `compose.yaml` pins `platform: linux/amd64` and Apple silicon runs it emulated (the test suite still runs in about 3 s). A native arm64 image would mean a community image or building our own.
11. **The first migration owns the extensions.** Our init script replaces the image's own, which would load PostGIS, topology and the tiger geocoder into the dev database. It only creates `testing`, so the dev and testing databases start empty and identical, and the migration's `down()` works on both.
12. **Host ports 8020 (app), 5452 (PostgreSQL), 6399 (Redis)**, SellBubble's plus 20 for the database and Redis, read from `.env`. No Vite port: nothing is built for a frontend.
13. **Cache and queues on Redis** in `.env.example` (ARCHITECTURE §2); sessions stay on the database. Tests use the array cache and the sync queue.
14. **`composer.json` requires PHP `^8.5`**, the stack's version, which also points Rector's PHP sets at 8.5. **Review** if Laravel's `^8.3` floor is preferred.
15. **Laravel Boost's generated files are git-ignored** (`boost.json`, `.mcp.json`, `.claude/`, `AGENTS.md`), as in SellBubble. Each developer runs `sail artisan boost:install --skills --mcp`, never `--guidelines`, so `CLAUDE.md` stays ours.
16. **Parallel tests get one database per worker** (`testing_test_1`, ...), Laravel's default, each migrated by its worker. SellBubble shares one database only because of its row level security roles.
17. **`sail up -d --wait`** in the README: PostgreSQL's healthcheck goes over TCP, so it turns healthy only after the image's first-start initialisation, and `composer setup` never meets a database that is still starting.
18. **Kept as Laravel ships them, for later steps:** `User` stays in `App\Models` until sign-in (step 1.4) moves it to the Identity domain (it moved earlier, in step 1.3a: entry 35), and the frontend skeleton (`package.json`, `vite.config.js`, the welcome page) stays for Filament's theme (step 1.5).

## Step 1.2 (task 002)

19. **The PostGIS image running emulated on Apple silicon is accepted** (owner's decision, entry 10).
20. **`composer.json` keeps `"php": "^8.5"`** (owner's decision, entry 14).
21. **Step 1.4 may edit task 001's `users` migration** instead of adding a second one, because nothing has been deployed (owner's decision). From the first deploy on, "never edit a merged migration" applies with no exception.
22. **CI runs on pushes to `main` and on pull requests only**, as in SellBubble (owner's decision): a branch with a pull request is checked once per push, not twice.
23. **Search matches from a trigram similarity of 0.25** (accepted by the owner), below pg_trgm's own 0.3 (`config('awez.search.similarity_threshold')`). Measured after `ArabicNormalizer` on PostgreSQL 18:
    - typos score from 0.27 (`مسشتفى` for `مستشفى`, two letters swapped) up to 1.0;
    - unrelated words score at most 0.09 (`مطعم` and `مستشفى`).
    
    At 0.3 the common swapped-letters typo would be missed. Search code must compare with this value (or set `pg_trgm.similarity_threshold`), not rely on the `%` operator's default.
24. **The API's middleware is global and acts on `/api/*` by path:** `AssignRequestId` (every request), `ForceJsonResponse` and `SetLocaleFromAcceptLanguage`, all three prepended in `bootstrap/app.php`. As route-group middleware, a 404 for an unknown route and a 405 would be thrown before the group runs, and would answer without the client's language.
25. **Other HTTP errors keep their status** (405, 503 in maintenance, ...), with the status's name as the code (`method_not_allowed`, `service_unavailable`) and a generic translated message. `server_error` is for 500 only. Headers such as `Allow` and `Retry-After` are kept.
26. **API rate limits: 60 requests a minute per signed-in user, 300 per IP address for guests** (accepted by the owner) (`config/awez.php`, `AWEZ_API_RATE_LIMIT_PER_USER` and `_PER_IP`).
    - The guest limit is high because Egyptian mobile networks put many customers behind one address.
    - The limiter asks the `sanctum` guard, so a resident who sends a token is counted alone even on public routes.
    - Behind a proxy, `TrustProxies` must be configured for the IP to be the client's (step 4.4).
27. **`MoneyCast` refuses rather than guesses:**
    - only `Money` is accepted;
    - an amount with more decimals than its currency throws instead of rounding;
    - a row's currency changes only if the currency column is set first;
    - negative amounts are allowed, for refunds.
28. **`PhoneNumber` accepts exactly the forms in task 002's brief**, plus spaces, dashes, Eastern digits and invisible direction marks. Not accepted: `+20 0…` (a country code with the trunk zero), parentheses and dots. It masks the national form (`010*****678`), and `PhoneNumberCast` takes only `PhoneNumber` objects. Its errors carry no context, because the rejected input may be a real number.
29. **Logs:**
    - `LOG_STACK=single,json`: Boost reads `laravel.log`, and `laravel.json` has one JSON object per line.
    - A `RedactLogs` tap on the `single`, `daily`, `stderr` and `json` channels replaces values under secret-looking keys (`password`, `token`, `secret`, `authorization`, `code`, `otp`, ...) with `[redacted]`.
    - It also masks Egyptian mobile numbers written as plain text in messages and context.
30. **API JSON is UTF-8:** Arabic is not sent as `\u` escapes, which take three times the bytes.
31. **Tests send no `Accept-Language` unless they set one** (`tests/TestCase.php`), because Symfony's test requests otherwise claim `en-us`.
32. **Validation messages come in Arabic from `laravel-lang/lang`** (owner's decision): a development dependency (15.39), whose Arabic files are published into `lang/ar` (`auth`, `pagination`, `passwords`, `validation`, and `ar.json`) and committed, so production needs no package. `sail artisan lang:update` refreshes them. Field names stay as sent (`حقل name مطلوب.`) until the API translates attribute names.
33. **Mutation testing runs with `composer test:mutate`** (pcov, minimum score 100), on the classes that declare `mutates()` in their tests: `MoneyCast` for now. It is not part of `composer check` or CI; run it when money code changes.

## Step 1.3a (task 003)

34. **Step 1.3 is split in two** (the brief): 1.3a, geography and content (task 003), and 1.3b, interaction and business (task 004, planned).
35. **`User` lives in `App\Domains\Identity\Models`.** Domain models are linked to their factories with `#[UseFactory]`, because Laravel's naming convention only finds factories for `App\Models`, and to their policies with `#[UsePolicy]`. Factories stay in `database/factories`.
36. **The morph map is enforced, with short names:** `user`, `property`, `provider`, `place`, `used_item`, `request`, `request_reply`.
    - `user` is there because Sanctum's `tokenable` is a morph too: tokens now store `user`, not a class name. A token created before this change would no longer resolve; nothing is deployed.
    - A model missing from the map throws when it is stored in a morph column.
37. **Points.**
    - `PointCast` writes `ST_SetSRID(ST_MakePoint(lng, lat), 4326)::geography` as a query expression. Laravel inlines expressions without bindings, so this SQL is built from the `Point`'s two range-checked floats, never from text. They are written with `%.15F`: plain decimals in every locale, exact for every coordinate in Egypt.
    - It reads the EWKB hex PostgreSQL returns, and compares by coordinates, so reading a model or setting the same place again is not a change.
    - `HasLocation`'s scopes use bindings and name `location` unqualified: Larastan requires literal SQL, and a join with another `location` column fails as ambiguous rather than silently.
38. **Search compares the term with words, not with the whole text: `strict_word_similarity()`.**
    - `similarity()` of a term with a whole `search_text` falls to 0.08–0.15 even for an exact word, so search cannot use it.
    - `strict_word_similarity()` compares the term with the best-matching whole words. It reproduces task 002's word-to-word measurements (0.273 for the swapped-letter typo, at most 0.091 for unrelated words), so the 0.25 threshold keeps its meaning.
    - `word_similarity()` is looser: 0.2 for an unrelated word.
39. **Search leaves out words under three letters, and the trigram operator is priced at its real cost** (owner's decisions; both land with step 2.6). Measured on PostgreSQL 18 with 20,030 properties, in a transaction that was rolled back:
    - *Short words.* At 0.25, a term that begins like a two-letter word, which Arabic text is full of, matches every text that contains that word: `منزل` scores 0.333 against `من`, `فيللا` 0.286 against `في`, `علاج` 0.286 against `علي` (normalized `على`), `لابتوب` 0.25 against `لا`. Step 2.6 leaves words under three letters out of `search_text` and out of search terms, keeps the threshold at 0.25 (the swapped-letter typo, 0.27, is still found), and recomputes `search_text` for the rows that exist then.
    - *The index.* The GIN index serves the search, written either way round (PostgreSQL turns `:term <<% search_text` into `search_text %>> :term` itself). It answered in 187 ms against 2,932 ms for a sequential scan, yet the planner chose the scan, because pg_trgm prices the operator's function at cost 1 per row. After `ALTER FUNCTION strict_word_similarity_commutator_op(text, text) COST 100` the planner chose the index by itself (177 ms). We host PostgreSQL ourselves, so the migration that runs this statement in step 2.6 has the extension's owner.
40. **Opening hours are Cairo wall-clock times**, the one exception to "time is UTC" (invariant 4): a shop opens at 09:00 whatever the offset is that day.
    - `OpeningHoursCalculator` reads the moment in `awez.display_timezone`, summer time included, and compares wall-clock seconds. Those differ from seconds elapsed since midnight on the two days a year Egypt changes its clocks, which it does at midnight.
    - An interval is open from its opening time up to, not including, its closing time. A closing time earlier than the opening time is on the next day; the same time for both means 24 hours. Several rows on one weekday are split shifts, and a weekday with no rows is closed.
41. **Deleting an account closes the resident's brokered listings and keeps them**, with their agreements and their leads, and blanks the resident's personal data (owner's decision; implemented in step 1.4). The platform's commission rests on those rows. The rest of a resident's content goes with the account. This task's `properties.user_id` cascades for every property, so step 1.4 also chooses how brokered ones survive: the account row stays with its personal data blanked (nothing cascades, and the deleting Action removes the rest of the content), or brokered properties get a nullable `user_id` with `nullOnDelete`.
42. **Reference data is never deleted from under content.** Properties, providers, places, used items and requests reference cities, districts, trades and place categories with `restrictOnDelete`; admins deactivate a row (`is_active`) instead.
    - A city's districts go with the city (the brief).
    - A place category with subcategories cannot be deleted.
    - A place an admin added outlives the account that claimed it (`nullOnDelete`).
43. **Review: the districts list is incomplete.** The seeder has the seven the brief names (the first, second, fourth, seventh, eighth and eleventh residential areas, and the industrial zone), without centres. The owner's full list, with a centre for each, goes in the seeder; admins can add districts in the panel from step 1.5.
44. **Icons are Lucide names** (`wrench`, `pill`, ...; accepted by the owner), each checked against Lucide's list. Lucide is the stroke set closest to the admin panel's Heroicons; the mobile app ships it.
45. **A place's phone takes Egyptian landlines too** (owner's decision, done in this task).
    - `PhoneNumber::fromMobileOrLandline()` accepts a mobile or a landline. `PhoneNumber::from()` stays mobile-only, for residents' numbers and anything a WhatsApp message goes to. `isMobile()` tells the two apart.
    - Landlines: area code 2 (Cairo and Giza) with 8 digits; 3 (Alexandria) and 13, 40, 45–48, 50, 55, 57, 62, 64–66, 68, 69, 82, 84, 86, 88, 92, 93 and 95–97 with 7. Menoufia, Sadat City's governorate, is 48. The list is Wikipedia's "Telephone numbers in Egypt" (edited 17 November 2026), which cites no plan from NTRA: a number refused by mistake is fixed by adding its code.
    - Left out: 15, the 10th of Ramadan's old code, whose ten digits read as a WE mobile number missing a digit; five-digit hotlines (16xxx, 19xxx); and parentheses around the area code, refused as they are for mobiles.
    - `PhoneNumberCast` takes mobiles only unless its column adds `PhoneNumberCast::LANDLINES`. A place's `phone` does. Its `whatsapp`, and an agreement's `owner_phone`, stay mobile: WhatsApp Business can run on a landline, but a shop's WhatsApp is almost always a mobile, and a landline there is more often a typo.
    - Logs mask landlines written as text, as they mask mobiles.
46. **Who may see what**, at the policy level until the endpoints of phase 2 add their own tests:
    - moderated content (properties, providers, places, used items): published rows to everyone, and the owner's own rows in any status;
    - requests: open ones to everyone, unless `expires_at` has passed, even before a job marks them expired; closed and expired ones to their owner only;
    - a reply is seen only by its author and by the request's owner, who cannot change it, so competitors do not see each other's offers (owner's decision: replies stay private);
    - a report is seen only by the resident who filed it, and a place nobody has claimed is changed only by admins.
47. **Money columns.** A required amount has a required `currency`; an optional amount has an optional `currency`, with a `CHECK` that an amount always has one. Two amounts on one row share `currency` (`price_from` and `price_to`), and `price_to` is not below `price_from`.
48. **Constraints beyond the brief's**, each a rule the data must never break:
    - a sale has no rent period (the brief's `CHECK` works both ways);
    - an agreement for a fixed amount has a currency, and ends after it is signed;
    - an offer ends after it starts;
    - a request has a trade only when it asks for a craftsman, and a place category only when it asks for a place.
49. **`provider_trades` has no id and no timestamps:** it is a pivot keyed by its pair, as the brief says, the one exception to "a UUID key and timestamps".
50. **Demo content.**
    - 30 residents own the listings, places, items, requests and reports. The 40 craftsmen have accounts of their own, because a profile is one per account: 70 users in all.
    - `DemoContentSeeder` throws outside `local` and `testing`, and `DatabaseSeeder` calls it only there.
    - It adds content on every run, so start from `migrate:fresh --seed`; the reference data is idempotent.
    - The demo agreement's commission rate is a placeholder (OPEN_QUESTIONS 1).
    - Seeders run with model events on (Laravel's `WithoutModelEvents` is removed), because `HasSearchText` fills `search_text` when a row is saved.
51. **Factories make content pending review**, as new content is. The states `published()`, `rejected()`, `paused()` and `inStatus()` set the moderation columns together.
52. **Larastan reads `casts()`** (`parseModelCastsMethod: true`), so attributes have their cast types: enums, `Money`, `Point`, dates. Each moderated model lists the moderation casts in its own `casts()`; a trait merging them at runtime is invisible to Larastan.
53. **"Newest first" can order by `id`:** UUID v7 keys are time-ordered, so lists need no separate `created_at` index.

## Step 1.3b (task 004)

54. **The rest of the data model:** domains `Conversations`, `Bookings`, `Reviews`, `Favorites` (`favorites`), `Alerts` (`search_alerts`), `Commissions`, `Promotions` and `CityGuide`. Laravel's `notifications` table (`make:notifications-table`) uses UUID morphs, and users are stored in it as `user`; it has no model of ours, and the Notifications domain gets its notification classes in step 3.4.
55. **Append-only tables are enforced by PostgreSQL:** `leads`, `booking_events` and `commission_entries`.
    - `App\Support\Database\AppendOnly::enable()` attaches triggers that refuse `UPDATE`, `DELETE` and `TRUNCATE` (which skips row triggers); `disable()` detaches them.
    - The SQL is literal, and the table is a bound `regclass`, so PostgreSQL quotes the names. Its three functions (`append_only_refuse`, `_attach`, `_detach`) are created or replaced on every call: `migrate:fresh` drops tables and their triggers but leaves functions, and a rollback leaves them too, which is harmless.
    - The models use `IsAppendOnly`: `save()` on an existing row and `delete()` throw `App\Exceptions\AppendOnlyViolation` before the database is asked, and rows record `created_at` only.
56. **Some rows keep their parents for good,** because their tables are histories or append-only (owner's decision). These can never be hard-deleted:
    - a user who is the resident or counterpart of a booking, the actor of a booking event, the resident of a lead, the recorder of a commission entry, or the sender of a message in someone else's conversation;
    - a property with leads or commission entries, and an agreement with commission entries;
    - a booking, and a lead that a correction or a commission entry points at.

    An account with history is never hard-deleted: step 1.4's account deletion blanks its personal data instead, as entry 41 does for brokered listings (owner's decision).
57. **A message keeps its sender's account** with `noActionOnDelete`, which PostgreSQL checks at the end of the statement. A conversation deleted with its resident takes its messages with it, but a member of staff whose messages stay in residents' conversations cannot be deleted; staff accounts are deactivated instead.
58. **Conversations.**
    - No counterpart means the platform answers, as on every brokered property: the owner's id is in neither the conversation nor its messages, which a test checks, and the owner cannot read them.
    - A resident has one open conversation per subject (a partial unique index); the subject is one of `property`, `provider`, `place`, `used_item` or `request_reply` (a `CHECK`).
    - A conversation goes with either participant's account. A brokered one's resident has leads, so that account cannot go (entry 56).
    - Only the participants see a conversation; nobody deletes one through the API, because a lead may point at it.
59. **Leads.** One live lead per conversation or booking (a partial unique index).
    - A correction is a new row that carries the voided lead's details and source, with `voids_lead_id` and a required `void_reason`. A lead is voided at most once.
    - A chat lead comes from a conversation, and a viewing lead from a booking (a `CHECK`).
    - No resident reads a lead through the API, not even the one it is about (`LeadPolicy` refuses everyone); admins see leads in Filament.
60. **The booking state machine** (`BookingStateMachine`; approved by the owner as proposed). The brief names the statuses and the actors; the transitions:

    | From | To | Kinds | Who |
    | --- | --- | --- | --- |
    | requested | confirmed | both | counterpart, platform |
    | requested | declined | both | counterpart, platform, system (nobody answered in time) |
    | requested, confirmed | cancelled_by_resident | both | resident |
    | confirmed | completed | viewings | counterpart, platform |
    | confirmed | on_the_way, in_progress | visits | counterpart |
    | confirmed | cancelled_by_counterpart, no_show | both | counterpart, platform |
    | on_the_way | in_progress, no_show | visits | counterpart |
    | on_the_way | cancelled_by_resident | visits | resident |
    | on_the_way | cancelled_by_counterpart | visits | counterpart, platform |
    | in_progress | completed | visits | counterpart |

    - "Platform" is the staff, who run brokered viewings; `no_show` means the resident did not show up.
    - A visit completes only from `in_progress`. Declined, completed, both cancellations and `no_show` are terminal.
    - The database also refuses `on_the_way` and `in_progress` for a viewing, and a viewing of anything but a property or a visit by anyone but a provider.
    - Rescheduling is not a status: it is an edit of `scheduled_at` with its own booking event, built in step 3.1 (owner's decision).
    - The table is built from `BookingTransition` objects in a method, not a constant: mutation testing runs only the tests that cover a line, and line coverage never reaches the inside of a constant.
61. **Reviews:** one per booking (a unique `booking_id`); a rating from 1 to 5; a reply comes with its date; `is_hidden` comes with `hidden_at`. That the booking is `completed` is the Action's check in step 3.2. Everyone sees a review unless an admin hid it, and its reviewer always does.
62. **`CommissionBalance`.**
    - `expected` is the sum of `expected` entries minus `cancelled` ones; `invoiced` and `collected` are their own sums; `outstanding` is invoiced minus collected.
    - Amounts are positive (a `CHECK`), and all of a property's entries are in one currency: Money refuses to add another.
    - Pest makes only two mutations of it, because its operators do not swap Money's `plus()` and `minus()`; the unit tests check every total.
63. **Search alerts** keep their query and its normalized `search_text`, which stays null without a query. A saving hook sets it, not a mutator: an attribute named `query` cannot have one, because Eloquent's static `query()` takes that name. `filters` is `jsonb`, `'{}'` until step 3.4 shapes it. A point and a radius come together. `search_text` has its GIN index, like every `search_text` column.
64. **Featured placements** are active from `starts_at` up to, not including, `ends_at`, unless cancelled (`active()`). Their morph columns are written by hand, so the brief's index on `(featurable_type, featurable_id, ends_at)` replaces the one `uuidMorphs` would add. One with no package was granted by an admin.
65. **Polymorphic columns list their short names in a `CHECK`**: what a conversation, a booking, a review, a favorite, a placement or a lead may point at. A wrong but mapped type, such as a favorite of a report, is refused.
66. **City guide.**
    - `phone_display` is text: emergency lines have three digits (`122`) and hotlines five, which `PhoneNumber` rightly refuses.
    - A duty pharmacy's `duty_date` is a Cairo calendar date, like opening hours (entry 40), while `starts_at` and `ends_at` are UTC.
    - A news item's author is kept with `nullOnDelete`, so an admin account can go, and a published item has a date.
67. **The emergency numbers** seeded for Sadat City are Egypt's national lines (kept by the owner): الشرطة 122، الإسعاف 123، المطافئ 180، طوارئ الكهرباء 121، طوارئ الغاز 129، طوارئ المياه 125. The city's hospitals and transport lines are still to come (OPEN_QUESTIONS 5).
68. **The morph map adds `conversation`, `message`, `booking` and `review`.** Messages and reviews can be reported.
69. **Demo interactions** (`DemoInteractionSeeder`, after `DemoContentSeeder`, in `local` and `testing` only).
    - A member of staff (`staff@awez-eh.test`) answers for the platform; admin roles come in step 1.5.
    - Every booking's history is walked through the state machine.
    - Every brokered conversation and viewing has its lead, and one chat lead is corrected.
    - The commission entries follow the agreement's rate on a deal of 1,800,000 pounds.
    - The two featured packages have demo prices (OPEN_QUESTIONS 2).
    - A pharmacy is on duty for each of the next 14 nights, 20:00 to 08:00 Cairo time.
70. **Two Rector rules don't fit Laravel code here:**
    - `RemoveUnusedPublicMethodParameterRector` is skipped for policies. The Gate reads a policy method's first parameter to decide whether a guest may be asked at all, so its parameters are a contract even when the answer ignores them.
    - A booking's events are `timeline()`, not `events()`: Rector reads `->events` as Eloquent's old `$events` property and renames it to `dispatchesEvents`.

## Step 1.4 (task 005)

71. **The `log` phone driver writes codes to a log: the one exception to "never log a code"** (invariant 8).
    - The code goes to its own channel, `phone_verification` (`storage/logs/phone-verification.log`). That channel is not redacted, and nothing else writes there. The number in the line is masked (`010*****678`).
    - No other channel ever receives the code; a test reads every log file to check.
    - Outside `local` and `testing`, this driver and the fake sign-in (`AWEZ_SIGN_IN_FAKE`) are refused (`IdentityServiceProvider`). The app serving requests refuses to boot with either, and anything else that resolves a driver, such as a queue worker or a command, throws when it does. Console commands that touch neither still run: Composer's `package:discover` boots the app during `composer install`, before CI or an image build has a `.env`, so the environment is `production` then. Production therefore needs `AWEZ_PHONE_VERIFICATION_DRIVER=whatsapp_inbound`, which step 4.3b builds.
72. **Deleting an account anonymizes it, and the row always stays** (DECISIONS 41 and 56; the choices beyond the brief below approved by the owner). This settles entry 41's two options. `DeleteAccount` does it all in one transaction, or none of it.
    - **Identity:** tokens, device tokens, social accounts and phone verifications are deleted.
    - **Personal data:** `name` becomes "حساب محذوف", in the default locale, because the name is stored data. `email`, `phone`, `avatar_url`, `password`, `district_id` and their dates are blanked. `status` becomes `deleted`, and `deleted_at` is set.
    - **Each domain cleans up its own rows** through its own Action:
        - `RemoveAccountProperties`: brokered properties are archived, with their agreements and leads.
        - `RemoveAccountUsedItems`: the brief deletes used items. A used item that something points at is archived instead, so no conversation, favorite, placement or report is left pointing at nothing.
        - `ArchiveAccountProvider`: the provider profile is archived.
        - `ReleaseAccountPlaces`: places lose their owner and stay as they are.
        - `RemoveAccountRequests`: requests without replies are deleted, and open requests with replies are closed.
        - `DeleteAccountFavorites`, `DeleteAccountSearchAlerts` and `WithdrawAccountReports`: favorites, alerts and open reports are deleted. Resolved and dismissed reports stay, as the record of what admins decided.
    - **Content the account left with others stays,** under the anonymous name: conversations, messages, bookings, reviews, leads, and replies it wrote to other residents' requests. Featured placements it bought stay too, since they are payment history.
    - **"Points at"** means any agreement, lead, commission entry, conversation, booking, favorite, featured placement or report. Polymorphic columns have no foreign key, so the Action asks each relationship (`isPointedAt()` on `Property` and `UsedItem`).
    - **Signing in again** with the same Google or Apple account creates a new user, because the account's social links were deleted.
    - **Not handled yet:** the account's database notifications. The Notifications domain gets its Actions in step 3.4.
73. **Finding the account at sign-in** (approved by the owner).
    - First by `(provider, subject)`.
    - Else by email, lowercased, and only when the provider says it is verified. An unverified email is never linked and never stored.
    - A suspended account found by its email refuses the sign-in (`account_suspended`), so a second provider cannot get around a suspension.
    - If the account with that email already has another account of this provider, a new user is created without the email, because emails are unique.
    - A new user's name is the one the app sends (Apple), else the token's, else "مستخدم أوز إيه".
74. **Tokens.**
    - There is one Sanctum token per device name: signing in again under the same name deletes the old token, and its push token with it.
    - Tokens never expire (owner's decision): `sanctum.expiration` stays null, Sanctum's default. A token ends on sign-out and on account deletion.
    - The platform is stored on the push token only (owner's decision): `PUT me/device-token` carries it, and sign-in takes none.
75. **ID tokens** (`IdTokenDecoder`, used by the Google and Apple drivers).
    - Only RS256 is accepted. `exp` and `iat` are required, with a 60-second leeway. php-jwt checks `nbf` too.
    - `aud` must be one of the configured client ids. While none are configured, every token is refused.
    - The keys are cached under the URL's hash, for their `max-age`.
    - The token's `kid` is read before the signature is checked. An unknown one refreshes the keys once. A key URL that cannot be reached refuses the token (401), because a 500 would only make the app retry.
76. **Phone confirmation details.**
    - The code's hash is an HMAC-SHA256 keyed by `APP_KEY`. A six-digit code hashed without a key is reversed in moments by anyone who reads the table. Rotating `APP_KEY` only invalidates the open codes.
    - The rate limits count `phone_verifications` rows over sliding windows (`RateLimit`, a pure class), so a replaced start still counts. `Retry-After` is the largest wait among the limits reached.
    - Starts are serialized per user with a row lock. A wrong attempt is counted and committed before the error is thrown, so a rollback cannot hand the attempt back.
    - `PhoneVerifier::start()` also takes the IP address, which the driver stores, and drivers say their `driver()`; the brief's signature had neither.
    - Known limit: deleting an account deletes its rows, and with them its counts. Getting around the limits that way needs a new Google or Apple sign-in each time.
77. **The `users` table** edits task 001's migration (DECISIONS 21).
    - `district_id` comes in the Identity migration, because districts are created after users.
    - `email` and `phone` are unique where not null (partial indexes), and emails are stored lowercased.
    - `CHECK`s pair each state with its date: a phone with `phone_verified_at`, `suspended` with `suspended_at`, `deleted` with `deleted_at`.
78. **Push tokens.**
    - There is one row per access token. `PUT me/device-token` answers 201 when it creates the row and 200 when it replaces it.
    - A push token names one app install, so if another access token held it (the phone signed in again, or changed hands), that row goes. Pushes then reach only the device's current account.
79. **Domain errors can carry `errors` and headers.** `DomainException::errors()` is how `verification_code_invalid` sends `attempts_left`, and `headers()` is how `too_many_attempts` sends `Retry-After`.
80. **A guest's request to a signed-in route is not counted by the `api` limiter:** Laravel's middleware priority runs `auth:sanctum` first, which answers 401 without doing any work. Public routes (sign-in) are counted per IP.
81. **Data objects are `spatie/laravel-data` classes** (owner's decision): `VerifiedIdentity`, `PhoneChallenge`, `ProfileChanges`, `SignedIn` and `IssuedPhoneCode` extend `Data`, and an arch rule keeps every domain's `Data` layer that way.
    - They are `final` with `readonly` properties, not `final readonly` classes: `Data` keeps a mutable context, and PHP allows a readonly class to extend only a readonly one.
    - `ProfileChanges` uses `Optional` for the fields `PATCH me` leaves out, and `UpdateProfileRequest::toData()` builds it with `from()`, mapping snake_case input to its properties.
    - `IdTokenClaims` moved to `Drivers` and stays a plain class: it is the decoder's view of a token, and nothing crosses a boundary with it.
82. **Seeing a user is not changing them:** `last_seen_at` is written through the query builder, so `updated_at` stays.
83. **`UserFactory` reads each user back after creating it,** so it has every column, as one loaded by a request does. Strict models throw on a column the factory did not set.
84. **The Identity tables' policies deny everything:** the rows are reached only through the token's own account (`me`), never by id.
85. **No config file may need a development package.** Laravel loads every file in `config/` at boot, and a production install (`--no-dev`) has no Scribe. `config/scribe.php` returns `[]` when Scribe's classes are missing. `BootWithoutDevPackagesTest` boots the app in a child process with Scribe's classes and service provider hidden, as `--no-dev` leaves it.

## Step 1.5 (task 006)

86. **Admin permissions count only inside the panel, and sit in the same policies as the resident rules** (ADR 0006).
    - A policy asks `$user->mayAdminister('Update:City')` beside its resident rules. That is true only when the request is inside the admin panel (`App\Support\AdminArea`, which the panel provider points at Filament's current panel), the account is active, and one of its roles holds the permission.
    - Through the API, an admin is a resident like any other. An admin who also signs in to the app with Google gets nothing from their roles there: no update and no view that a resident would not get. API lists are scoped queries, not `viewAny` checks, and every ability needs the panel.
    - Residents hold no role and no permission.
    - Spatie's permission gate (an ability named like a permission) stays on, but no policy ability is named like one (`update` against `Update:City`).
    - `super_admin` holds every permission explicitly (`SyncAdminRoles`). Shield's gate shortcut (`define_via_gate`) is off, because it would grant every ability everywhere, the API included.
    - Shield's generated policies are off: policies stay one per model, written by hand. Shield names the permissions (`Affix:Subject`, PascalCase), and its roles screen lists them; a test keeps `AdminPermissions::all()` equal to Shield's catalogue.
    - The panel runs with `strictAuthorization()`: a missing policy method is an error, not "allowed".
87. **Roles and permissions** (spatie/laravel-permission): `super_admin`, `moderator`, `data_entry` and `sales` (ARCHITECTURE §4), seeded everywhere by `ReferenceDataSeeder` through `SyncAdminRoles`.
    - Seeding is idempotent and only adds, so permissions a super_admin gives a role on the roles screen stay.
    - This step's defaults: `super_admin` everything; `moderator` users (view, suspend, reactivate, show a number); `data_entry` cities, districts, trades and place categories (view, create, edit, reorder); `sales` users (view).
    - The four roles cannot be deleted on the roles screen; a role added there can.
    - The tables come from the package's stub, with `model_id` a UUID, an index on `role_has_permissions.role_id`, and no teams. Roles and permissions keep the package's integer ids, like framework tables (DECISIONS 9).
88. **Who enters the panel:** a user with an admin role, a password and an active account (`User::canAccessPanel()`); anyone else gets 403.
    - Two-factor authentication with an authenticator app (Filament's, with recovery codes) is required: an admin without it is sent to set it up before any page. Its secret and recovery codes are stored encrypted, in two new `users` columns.
    - Filament limits sign-in attempts to 5 a minute per IP address, and the two-factor challenge separately per user.
    - An admin suspended or deleted while signed in is signed out on the next request (`AuthenticateAdmin`, which extends Filament's `Authenticate` so Laravel's middleware priority keeps it first).
    - Suspending an account also deletes its web sessions, as well as its API tokens.
    - Deleting an account through the API removes its roles and authenticator, and refuses the last active super_admin (`last_super_admin`, 409), who also cannot be suspended or lose the role.
89. **`awez:create-admin`** creates an admin, or promotes the account with that email, keeping its name. It is the only way to make the first super_admin, in every environment.
    - The password is asked twice, hidden, and never taken as an option, so it stays out of shell history. `Password::defaults()` is at least 12 characters.
    - It prints the email and the role, nothing secret, and refuses a suspended or deleted account.
    - The only admin with a known password is `DemoAdminSeeder`'s `admin@awez.test`, in local and testing only.
90. **The activity log** (spatie/laravel-activitylog, log name `admin`) records admin actions only.
    - Reference data (cities, districts, trades, place categories) logs its fillable fields, before and after, when changed inside the panel (`LogsAdminChanges`); seeders, the API and jobs are not admin actions and are left out. Locations are left out too.
    - Users are never logged by model events. Their Actions write one entry each, with the admin, the reason, and before and after for statuses and roles: `SuspendUser`, `ReactivateUser`, `UpdateUserRoles`, `RecordPhoneReveal` (who looked at a number, never the number) and `CreateAdmin`. A test proves no name, email or number reaches the log.
    - The table uses UUID morphs and `jsonb`, indexed by subject, causer, event and time.
    - The read-only page (`سجل النشاط`) is for `View:ActivityLog`, which is `super_admin`'s by default.
91. **The panel's look and language** (docs/design/ADMIN_PANEL.md).
    - The theme is Filament's own (`make:filament-theme`), built by Vite inside Sail and in CI. The brand colours are the panel's colour map, and the theme file adds the background, the radii and the dark stat card.
    - Readex Pro is self-hosted (entry 96).
    - The language is the admin's `users.locale` (`SetAdminLocale`), Arabic before signing in, switched from the user menu; Filament's Arabic translations make the layout right to left.
    - The navigation groups are an enum in the design's order. Reference data, users, roles and the activity log sit under النظام, the only group with entries yet (approved by the owner).
    - Lucide icons are drawn from `mallardduck/blade-lucide-icons` (owner's approval). Reference data picks from `App\Support\LucideIcons`, and every name there is a real Lucide icon (checked against the package's 2,416).
92. **Filament's notification bell reads `notifications.data` as JSON**, and Laravel's table stored it as text; a migration makes it `jsonb`.
93. **The users list** shows numbers masked; the full number appears only on demand, for roles allowed it, and the log records each time.
    - Search: a number typed any way finds its account through the unique index; otherwise the search is by email (exact) or part of the name. The name search scans the table, which is fine at this size; a trigram index can come when it is not. Search terms are not split, so `0101 234 5678` is one number.
    - "Joined" sorts by `id` (UUID v7, DECISIONS 53). Status has a new index for its filter; the other filters ask indexed foreign keys.
94. **The dashboard** has the three widgets whose data exists: the review queue, listings published by kind, and new users with the share that confirmed a phone.
    - The period is today (from midnight in Cairo), the last 7 days or the last 30: rolling windows, so a period compares with one of the same length (approved by the owner).
    - The review queue is the whole queue, whatever the period: a queue filtered by date would hide its oldest items, which are the ones that matter (approved by the owner).
95. **Only two panel middleware are persistent** (re-run on Livewire's own requests): `SetAdminLocale` and `AuthenticateAdmin`; Filament makes its own persistent. Making the whole list persistent ran `StartSession` and `EncryptCookies` a second time inside every Livewire request. That replaced the session and signed the admin out on the next request: the real run found it when the notification bell lazy-loaded. A test pins the persistent list.
96. **Readex Pro is self-hosted** (owner's decision): no font CDN at run time.
    - Laravel's Vite plugin downloads it at build time (Bunny's files, weights 300 to 700, the Arabic and Latin subsets, each with its unicode range) into `public/build`.
    - The panel uses Filament's local font provider and prints the build's font faces in its head (`Vite::fonts('readex-pro')`).
    - The build needs the network; a page never does. A test checks the sign-in page names no font host and loads the build's files.
97. **Western digits (0-9) everywhere in the admin panel**, numbers, money and dates included, with the text in Arabic (owner's decision; the mobile app's choice stays open, OPEN_QUESTIONS 7).
    - For Arabic the number locale is ICU's `ar-u-nu-latn`, Arabic with the Latin numbering system: `1,234,567.5` and `42,500.00 ج.م.`. English stays `en`.
    - It is set in one place (`App\Support\AdminNumbers`): `SetAdminLocale` gives it to Laravel's `Number`, and the panel provider gives it to Filament's tables and schemas, read per request, since each admin has their own language.
    - Carbon already writes Western digits in Arabic dates (`25 نوفمبر 2026`).
    - Tests render the panel's pages in Arabic and find no Arabic-Indic digit.

## Step 2.1 (task 007)

98. **Packages** (owner's approval): `spatie/laravel-medialibrary` 11.23.14 (with `spatie/image` 3.9.10), `league/flysystem-aws-s3-v3` 3.35.3 (with `aws/aws-sdk-php`), `spatie/laravel-settings` 3.10.2, and Filament's `filament/spatie-laravel-media-library-plugin` 5.12.0 for the panel's image field and column.
99. **Where files go** (ADR 0007).
    - Every collection takes its disks from `config('awez.media.disk')` and `config('awez.media.private_disk')` (`MEDIA_DISK`, default `public`; `MEDIA_PRIVATE_DISK`, default `local`); no code names a disk (an arch test reads `app/`). R2 is two disks on the `s3` driver, `r2` (public bucket, its public domain) and `r2_private` (no URL), used once `.env` names them.
    - **A photo's cleaned original is on the private disk; only its two sizes are public** (approved by the owner). The brief put photos on the public disk; the real run showed that a size's URL gives away the original's (`.../conversions/photo-thumb.webp` → `.../photo.jpg`), which answered 200. Now it answers 403, and "public URLs only for the two sizes" holds for anyone, not only for the API.
    - Agreements' documents are private entirely: no size, no URL. An admin holding `ViewDocuments:PropertyAgreement` (`super_admin` and `sales` by default, DECISIONS 106; a Shield custom permission until the agreements' screen in step 2.2) gets a signed URL for 5 minutes, made when they click, and each one writes `viewed_private_media` in the activity log.
100. **Cleaning before storing** (`App\Domains\Media\Images\ImageCleaner`, Imagick).
    - The type is read from the content (finfo); JPEG, PNG and WebP are accepted. ImageMagick is told the decoder (`JPEG:path`), so it never chooses one from the file (its SVG, PostScript and MSL decoders are never reached), and reads the first frame only.
    - **HEIC is refused**: Sail's ImageMagick lists HEIC, but its libheif has no HEVC decoder (`Unsupported codec`), so a phone's HEIC cannot be read. The app sends JPEG (approved by the owner; OPEN_QUESTIONS 8).
    - The header is read first and a canvas over 120 megapixels is refused before decoding (a small file can declare a huge canvas). A JPEG over twice the cap is decoded at a reduced scale (`jpeg:size`, asking for twice the target, since libjpeg builds round the scale down or up), then resized to the exact cap; under that the hint is not set, since libjpeg would enlarge.
    - Then: upright from the EXIF orientation, every profile and property stripped except the colour profile (so a phone's wide-gamut photo keeps its colours), CMYK to sRGB, transparency onto white, at most 2560 px on the long side, written as a progressive JPEG at quality 85 named `photo.jpg`. The uploaded bytes and the client's file name are never stored.
    - The Filament plugin's own upload stores the file as it comes; the panel's field saves through the same `AddImage` instead.
101. **Two WebP sizes**: `thumb` 480 px wide and `large` 1600 px wide, quality 80, `Fit::Max` (never enlarged), made by Medialibrary's own job on the `media` queue after the commit. Running it twice writes the same files (tested). `composer dev`'s worker listens to `default,media`; production's must too. The API answers `processing: true` and null URLs until both exist.
102. **Pending uploads**: the app uploads photos before the listing exists. A pending upload is its uploader's alone for 24 hours; anyone else's, or an expired one, is not found (404, the same as a missing id). `AttachUploads` hands the media rows to the listing in the order given, after what the collection holds, within its limit, all or nothing, under row locks; the files stay where they are (each media row has its own folder), so nothing is copied in the transaction and the sizes already made are kept. An hourly job (`ShouldBeUnique`, on the `media` queue) deletes expired uploads with their files.
103. **The API's shape.** A photo is `id`, `thumb_url`, `large_url`, `width`, `height` and `processing`; an upload adds `expires_at` and carries the upload's id. The account's `avatar_url` is its uploaded picture's small size, else the Google or Apple picture. Uploads and avatars share a budget per account per hour (`MediaSettings`, 60). `PUT /me/avatar` accepts a real multipart PUT (Symfony parses it with `request_parse_body`); Scribe documents it as a POST with `_method=PUT`, which Laravel accepts too.
104. **Settings pattern** (`spatie/laravel-settings`, first use).
    - A settings class lives in its domain's `Settings/` folder and is listed in `config/settings.php` (no discovery). Its defaults are a migration in `database/settings`, run by `migrate` with the others; it never runs again, so it never undoes an admin's change.
    - Each group has its own panel page behind a `View:<Page>` permission (`super_admin` by default) and saves through an Action that writes the changed values, before and after, in the activity log (`AdminLog::recordSettings`, with the group in place of a subject).
    - Tests change settings with `Settings::fake()`, never by writing the table.
    - The first group is `MediaSettings` (إعدادات الصور under النظام): the file size (10 MB), uploads per hour (60), and the count of each collection that holds more than one file. A collection of one (an avatar, a logo) is one by nature, not a setting. Collections and their limits are declared on each model (`InteractsWithMediaCollections`), and `media` and the new owners are in the morph map.
105. **Deleting an account** deletes its uploaded picture and its pending uploads, with their files (`DeleteAccountMedia`). Listings' photos go with the listings: Medialibrary deletes a model's media when the model is deleted; an archived listing keeps them.
106. **Sales opens agreements' documents by default** (owner's decision): the seeded `sales` role holds `ViewDocuments:PropertyAgreement`, since sales brings the deals the agreements cover. Each URL is still signed for 5 minutes and logged. Seeding adds it to an existing `sales` role and takes nothing away; a super admin can still remove it on the roles screen.

## Step 2.2 (task 008)

107. **The public list** (`GET /api/v1/properties`) reads published rows only, 20 a page by cursor.
    - Every filter and sort has an index, partial on published rows (`id`; `price, id`; `area_m2`; `bedrooms`; `finishing`; `furnished`; `brokered`), beside the existing `purpose, type`, `district_id` and the GiST `location`. With 16,824 published rows, newest and both price sorts read 21 rows from their index (under 1 ms); the report has the plans.
    - Multiple values are arrays (`type[]=apartment&type[]=villa`). Prices are pounds with up to two decimals, read as `Money`. Booleans in the query string are `true`, `false`, `1` or `0`.
    - "Near" is `lat` and `lng` with `radius_m` from 100 m to 20 km, 5 km when left out. `nearest` needs them and orders by the distance in whole metres, then the id. The distance is a column of a subquery, so the cursor compares it like any column. With 3,100 properties within 5 km it took 229 ms; PostGIS's index ordering (`<->`) is the next step if the city grows that dense.
108. **Editing a published property** (approved by the owner). Changing only the price, or removing or reordering photos, keeps it public. Any other field, or a new photo, sends it back to `pending_review` and hides it until a moderator approves it again; it keeps its first publication date. A rent's period can change; its purpose cannot (a sale that becomes a rent is listed again). Sold, rented and archived properties are not edited (`not_editable`, 409). The owner is told nothing when an edit sends it back: their answer shows `pending_review`.
109. **A public location is rounded to 3 decimals** (about 100 m), marked `exact: false`. The exact pin is someone's home: only its owner (through the API) and admins (in the panel) see it.
110. **The content status machine** (`App\Domains\Moderation\Support\ContentStatusMachine`, pure, mutation score 100) is shared by properties now and craftsmen, places and used items next (ADR 0008).
    - The owner submits (`draft → pending_review`), pauses (`published → paused`), resumes, marks sold or rented, and archives any status but sold, rented and archived. A moderator approves and rejects what waits (`pending_review`) and takes down what is public (`published → rejected`); rejecting and taking down need a reason.
    - **Resume** (approved by the owner): a paused property goes back to the public directly, unless its owner changed something that needs review while it was paused; then it goes to review first. A `changed_since_review` flag, on all four moderated tables, remembers it.
    - **Resubmit** (approved by the owner): a rejected property goes back to review only after an edit (any edit, the price included), so a refusal is never sent back unchanged. Its only other move is archive.
    - **Sold or rented** follows the content's deal: a sale ends as sold, a rent as rented, a used item as sold, a craftsman or a place as neither.
    - Each domain keeps its own Actions (`SubmitProperty`, `ApproveProperty`, ...), all through `ChangePropertyStatus`: a row lock, the machine, the columns of a review, an activity entry and an event after commit. A refused move answers `action_not_allowed` (409) with the actions allowed instead.
111. **Brokered properties never lead to their owner** (invariant 2).
    - Their advertiser is the platform: `{is_platform: true, name: "عاوز إيه"}`, with no id, picture, date or number of the owner.
    - `POST /properties/{id}/contact` answers `contact_through_platform` (409); for other published properties it gives the owner's number and a `wa.me` link, 30 times an hour per account (`AWEZ_CONTACT_RATE_LIMIT_PER_HOUR`).
    - No property response carries an advertiser's user id, brokered or not. A test walks every property endpoint and searches the JSON for a brokered owner's number (four forms), id, email and name; the real run did the same on demo data.
112. **Residents' listings.**
    - Listing needs a confirmed number (`phone_required`, 403; approved by the owner): it is how others reach the owner.
    - Limits (`RealEstateSettings`, on إعدادات العقارات): 10 listings that are not sold, rented or archived (drafts and rejected ones count), and 5 created in the last 24 hours (rolling, not since midnight).
    - `brokered`, the status, the owner and the view count are never taken from a resident.
    - On edit, `photos` is the whole ordered list (`ArrangeCollection`, Media): ids of photos it keeps and of uploads it adds. A photo left out is removed, its files deleted after the commit. Another listing's photo id is refused like someone else's upload (`upload_not_available`).
    - Someone else's unpublished property answers 404 everywhere; a published one answers 403 to any change.
113. **Views** count once a day (UTC date) per account, or per hashed IP address for guests, never the owner's own, without touching `updated_at`.
114. **Status history:** moderators' moves go to the `admin` log, owners' to a new `content` log. Both are a property's history on its page (`ContentLog`). An edit that sends a property back to review is logged too (`edit`).
115. **The owner's notification** (approved, rejected, taken down, with the reason) is a database notification written in the owner's language (`User::preferredLocale`). It is sent when the event fires, after the commit, not on a queue: it is one insert. Push comes with step 3.4, queued.
116. **المراجعة** lists one tab per reviewable kind (`ReviewableKind`, registered in `ReviewKinds` by the panel provider), oldest first. Approve is one click; reject asks for a common reason (`RejectionReason`, written in the owner's language) or free text. The sidebar badge and the dashboard's محتاج قرارك count what the admin may review.
    - Permissions (approved by the owner): moderators review (`Approve`, `Reject:Property`, `View:ReviewQueue`).
    - Sales lists brokered properties, records agreements and sees a brokered owner's number (`Create`, `MarkBrokered`, `RevealOwnerPhone:Property`, `ViewAny`, `View`, `Create:PropertyAgreement`).
    - Super admins hold everything. In the panel a property's page needs `View:Property` whatever its status.
117. **Brokered listings in the panel.**
    - A sales admin creates one with its agreement. It is owned by the owner's account, or by the platform account (`awez:platform-account`, `AWEZ_PLATFORM_ACCOUNT_EMAIL`, an account with no way to sign in) when the owner has none. It waits for review like any listing (invariant 9; approved by the owner). The platform account keeps `platform@awezeh.com` for now (owner).
    - Recording an agreement on an existing property makes it brokered.
    - Agreements are never edited or deleted: a change is a new agreement.
    - A brokered property's "show number" shows its latest agreement's number; a resident's shows their account's.
    - The log names the property, never the owner's name or number.
    - Admins do not edit residents' text: a moderator who wants a change rejects with a reason.
118. **Demo photos** are drawn with GD (a building, its windows and a sky, varied per property) and go through `AddImage` like real ones (`DemoPhotosSeeder`, three per property, skipped by the test suite with `AWEZ_DEMO_PHOTOS=false`). Masked numbers in the panel are written left to right (`dir="ltr"`): inside Arabic text `010*****678` read `678*****010`, on the users' screen too.

## Step 2.3 (task 009)

119. **What task 008 built is shared now** (ADR 0009, which amends ADR 0008; **Review, approved by the owner (entry 156)**). Each piece is written once, in `App\Domains\Moderation` unless said otherwise, and real estate uses it as craftsmen do. Task 008's tests pass unchanged, but for one line: the test that lists the review kinds now expects `providers` beside `properties`.
    - **The transition:** `ChangeContentStatus` (row lock, the machine, the review's columns, the activity entry, the event after commit). ADR 0008 said each domain would copy `ChangePropertyStatus`; instead each domain's own Action (`ChangePropertyStatus`, `ChangeProviderStatus`) calls the shared one for its own model, naming its own event per action. The named Actions (`SubmitProperty`, `ApproveProvider`, ...) stay, as CLAUDE.md asks.
    - **The edit rule:** `ContentEditPolicy` (pure, mutation tested: the fields a domain lets change on published content without review; a new file always needs review, a removed or moved one never) and `EditContent` (the lock, `not_editable`, the status after the edit, the `changed_since_review` flag, the log). The domain's Action makes its changes in a closure and says what changed. `ArrangeCollection` now answers whether files changed and whether any were added.
    - **The contact reveal:** `RevealOwnerContact` with `OwnerContact` and `contact_unavailable`; one request (`ContactOwnerRequest`), one resource (`OwnerContactResource`). Real estate refuses brokered properties first, in its own Action.
    - **The owner's side of the API:** `OwnerActionRequest` for the moves of a route-bound model, and `OwnerStatusFields` (`status`, `rejection_reason`, `changed_since_review`, `editable`, `allowed_actions`, `created_at`).
    - **A public location:** `Point::rounded()` and `LocationFields` (3 decimals, `exact: false`), in `App\Support` and the API's resources.
    - **The review's notification:** `ContentReviewed` and the listener `NotifyOwnerOfReview`, extended by each domain (`PropertyReviewed`, `ProviderReviewed`); events extend `ContentStatusChanged`.
    - **Policies:** `AnswersForModeratedContent` (published or own to read; own to change; published to ask for the number; anything else is missing). Models implement `ModeratedContent`.
    - **The panel:** `ReviewsModeratedContent` (what a review kind does the same way), `ModerationFields` (status badge, status tabs, history), `ModeratesRecord` (approve, reject and take down on a record's page) and `ReasonForm`. Filament classes must be final (an arch rule), so these are traits and helpers, not base classes.
    - Also moved: `phone_required` to Identity (every kind of listing needs a number), the rules every content request shares to `SharedRules`, the districts of the options to `ListDistrictOptions`, the distance column to `HasLocation::withDistanceFrom`.
120. **A craftsman's profile** (`/api/v1/me/provider`): one per account, found from the token's account and never from an id, so no request can name someone else's.
    - It needs a confirmed number, as a property does (DECISIONS 112). It is created as a draft, or sent to review with `submit`.
    - Trades are 1 to 5 active ones, one of them primary; on edit the list and its primary are sent together. The price list is replaced as a whole, in order, up to 20 lines; a line may have a price, a range, or none. The service radius is 1 to 30 km, checked by the database too.
    - **Edits** (the brief's rule): the price list and the service radius keep a published profile public, as removing or reordering photos does. The name, the bio, the trades, the district, the pin, the years, a new picture or a new work photo send it back to review.
    - `is_available` is off and not editable until craftsman mode (step 4.2). The rating, the jobs done, the badge and the status are never taken from the craftsman.
    - **An archived profile is closed for good** (**Review, approved by the owner (entry 156)**). Archive is terminal in the shared machine and an account has one profile, so a craftsman who closes it cannot open another through the app: `POST` answers `provider_exists` with the status. Pausing is the way to stop for a while. Reopening would be a new owner's move (say, `reopen`, back to draft, keeping the rating); it is not built.
121. **The public list** (`GET /api/v1/providers`) reads published profiles only, 20 a page by cursor.
    - Filters: `trade_id[]` (any of them, primary or not), `district_id`, `verified`, and `lat` with `lng`: the craftsmen **whose own service radius reaches the point**. The query asks first for 30 km, the largest radius anyone may have, which is a constant the GiST index can serve, then for each craftsman's own radius.
    - **The default order is a Bayesian average** (**Review, approved by the owner (entry 156)** for its two numbers): `(rating_sum + 20) / (rating_count + 5)`, as if every craftsman started with 5 reviews of 4 stars. One five-star review gives 4.17; forty reviews averaging 4.8 give 4.71; no review gives 4.0. The numbers are `config('awez.services.rating')`, and the expression index `providers_published_rating_index` holds the same two: changing them needs a migration that rebuilds the index, and a test compares the index with the config. The query sends them as bound values; PostgreSQL plans with the values in place and reads the order from the index (a test checks the plan).
    - What residents read is the plain average to one decimal (`"4.6"`) and the count, computed from the two integers.
    - Sorts: `rating`, `jobs_done`, `newest` (each from a partial index on published rows, under 1 ms with 15,050 published) and `nearest`, which needs a location.
    - `nearest` and the "reaches the point" filter compute a distance for every published craftsman within 30 km: about 70 microseconds each (1 second for 15,050 spread around the city; about 70 ms for 1,000). Fine for one city (OPEN_QUESTIONS 10).
    - A public profile's pin is rounded like a property's (DECISIONS 109). No answer carries the account's id, email or number: the number comes from `POST /providers/{id}/contact`.
122. **Verification and the privacy of ID images** (a privacy decision; **Review, approved by the owner (entry 156)** for the upload path).
    - `providers.verification` moves `unverified → pending → verified | rejected` through `RequestVerification`, `ApproveVerification` and `RejectVerification`, by a small pure flow (`VerificationFlow`, mutation tested). A refused craftsman may ask again; a rejection needs a reason. It is apart from moderation: an unverified profile can be published, and approving a profile decides nothing about the badge.
    - **The images are sent straight to `POST /me/provider/verification` as a multipart form** (`id_front`, `id_back`, optional `holding_id`), not through `POST /uploads` as the brief put it: a pending upload gets two public sizes, and an ID must never have a public file. They are cleaned like any photo (no location, no camera data) and kept in the private collection `verification_documents`, with no size and no URL.
    - Only admins who decide verification (`Verify:Provider`, moderators and super admins) open them, through a signed link for 5 minutes, each opening logged.
    - **The images are deleted 30 days after the decision** (`awez.services.verification.documents_kept_days`), rows and files, by a daily job that is idempotent. A request still waiting keeps its images. The decision, who made it and when stay on the profile and in the activity log, which also records the deletion.
    - A new request after a refusal replaces the old images. If one image of a request cannot be read, none is kept. Deleting the account deletes the images at once and drops a request still waiting.
    - The craftsman is told of the decision by a database notification in their language. The listed reasons are an unclear photo, a name that does not match, and an expired ID, beside free text.
123. **One budget for asking owners' numbers** (**Review, approved by the owner (entry 156)**). `POST /properties/{id}/contact` and `POST /providers/{id}/contact` share the `contact` limiter: 30 an hour per account for all kinds together (it was 30 for properties alone), so numbers cannot be collected kind by kind. Places show their number directly (step 2.4) and are outside it.
124. **الصنايعية in the panel.**
    - Under المحتوى, read-only: status tabs, filters by trade, district and verification, and the craftsman's page with photos, prices, the pin, the owner (number masked; "show number" for those allowed any account's number, logged), the verification, the status history and the moves allowed now. Admins do not write a craftsman's text.
    - A tab **طلبات التوثيق** on the list, for those who decide them: the requests waiting, oldest first, with a count. The decision is taken on the craftsman's page.
    - The kind **الصنايعية** is registered in المراجعة; a profile whose verification waits is flagged there.
    - Permissions (**Review, approved by the owner (entry 156)**): moderators hold `ViewAny`, `View`, `Approve`, `Reject` and `Verify:Provider`; data entry holds `ViewAny` and `View`; sales holds none; super admins all. The sidebar says الصنايعية, as the brief does (the design's wider label, الصنايعية والخدمات, can come when services other than craftsmen exist).
125. **Demo craftsmen** have a drawn portrait and two drawn work photos through the real path, the price lists they had, reviews and finished jobs for most of the published ones (so the orders show something), and about 60% of the published ones verified.
126. **Found on the way.** `SyncAdminRoles` forgets the permissions' cache before it reads: the cache is shared by a developer's two databases, and seeding a fresh `testing` database after using the panel failed on permissions that were cached but not there. `SignPrivateMediaUrl` loads the file's owner itself.


## Step 2.4 (task 010)

127. **"Open now" is answered by the database** (`Place::openNow($moment)`), so a page of open places can be asked for.
    - Opening hours are Cairo wall-clock times (entry 40). The moment is turned into the city's weekday and time of day in PHP, by the same clock `OpeningHoursCalculator` uses, and the rows are compared in SQL as the calculator compares them: a shift is open from its opening time up to, not including, its closing time; one that does not close later than it opens counts for its own day from its opening and for the next day until its closing; the same time twice is 24 hours.
    - The conversion is done in PHP and not with PostgreSQL's `at time zone` on purpose: the two keep their own copies of the time zone rules, and Egypt's summer time changed in 2023. One clock means the filter and the label can never disagree.
    - A test builds 120 places with random weeks (closed days, one shift, past midnight, split shifts, 24 hours from midnight or from any minute, and anything at all) and compares the scope with the calculator at 1,148 moments: 400 random ones over four weeks, the exact opening and closing minutes of 60 real rows with the second on each side, on their day and the day after, and 14 moments around each of 2026's two clock changes.
    - `OpeningHoursCalculator::stateAt()` also says when the state changes next. Shifts that touch count as one (open until midnight and from midnight closes when the second ends); a place open through the whole week ahead never closes. The API writes it as the app shows it: `يقفل 11:00 م`, `يفتح 5:00 م`, `يفتح بكرة 9:00 ص`, `يفتح الأحد 9:30 ص`, `مفتوح 24 ساعة`, in the reader's language, with Western digits (OPEN_QUESTIONS 7 decides the app's digits).
    - A place with no hours entered is neither open nor closed: `is_open` is null, and the "open now" filter leaves it out.
128. **What everyone sees of a place** (`GET /api/v1/places`, `/places/{id}`, `/places/{id}/items`, `/places/{id}/offers`, `/places/options`).
    - **A place's phone and WhatsApp are shown directly, and its location exactly** (a privacy decision, as the brief asks). They are a business's public number and address, printed on its sign: not a person's. So a place is outside the shared `contact` budget (entry 123) and its pin is not rounded (entry 109 rounds homes and craftsmen). Nothing of the owner's account is in any answer: no id, name, email or number. A test searches every public answer for the owner's and a claimant's number (four forms), id, email and name.
    - The list reads published places only, 20 a page by cursor. Filters: `category_id` (a parent includes its subcategories), `district_id`, `lat`/`lng`/`radius_m` (5 km unless asked, 20 km at most), `open_now`, `delivers`, `has_offers` (an offer running now). Sorts: `newest` (default) and `name`, each from a partial index on published rows, and `nearest`, which needs a location and adds `distance_m`.
    - Every place carries `opening` (open or not, the next change, the label) and the week's `hours`. A place's own page adds its items and the offers running now; a row of a list carries `has_offers` only.
    - **Items are grouped under headings** (**Review, approved by the owner (entry 156)**): a new nullable column `place_items.section` ("مشروبات"). The brief says "grouped as the owner orders them" and the table had no group. Headings and items are both in the owner's order; a heading comes where its first item is; items without one form a group whose `section` is null.
    - `claimable` says the place has no owner yet.
129. **Owners' places.**
    - `POST /api/v1/places` needs a confirmed number, as every listing does (entry 112). A place is created as a draft, or sent to review with `submit: true`, like a property and a craftsman's profile (the brief says "pending review"; the app sends `submit: true` to get exactly that, and a draft lets an owner finish the menu first). An account may own several places; there is no limit on how many (OPEN_QUESTIONS 14).
    - **Edits** (the brief's rule): the phone, the WhatsApp number and `delivers` keep a published place public, as removing or reordering photos does. The name, the category, the description, the district, the address note, the pin, or a new logo, cover or photo send it back to review.
    - **Hours, items and offers are not reviewed** (the brief; reports handle abuse, step 2.9) and never change a place's status. They have their own endpoints, which work while the place is not archived. `PUT /places/{id}/hours` replaces the week; two shifts may not share a moment, Saturday night into Sunday included (`opening_hours_overlap`, a pure rule: `OpeningWeek`).
    - An item has a name, an optional heading, description, price (Money; none means "ask in the shop") and photo, and may be marked not available; items are reordered with `PUT /places/{id}/items/order`. A place holds 300 items at most (a constant).
    - An offer has a title, a window in UTC and an optional photo. **A place may have 5 offers that have not ended**, running or still to start (`PlaceSettings::active_offers_per_place`, on إعدادات الأماكن): counting the ones still to start stops a queue of offers. Bringing an ended offer back counts again. Everyone sees the offers running now; the owner sees all of theirs.
    - An item or an offer is found only inside its own place (`/places/{place}/items/{item}`): under any other place it answers 404, the owner's own places included.
    - Someone else's unpublished place answers 404 everywhere; a published one answers 403 to any change, hours, items and offers included.
130. **Claims** (`POST /api/v1/places/{id}/claim`; a privacy decision; **Review, approved by the owner (entry 156)** for the upload path).
    - A resident with a confirmed number claims a published place nobody owns, with a note and one to three images of proof (the shop's sign with them, or its commercial register). One claim per place and account may wait at a time (a partial unique index); a refused resident may claim again.
    - **The proof is sent straight to the claim endpoint as a multipart form**, not through `POST /uploads` as the brief put it, for the reason of entry 122: a pending upload gets two public sizes, and a commercial register must never have a public file. The images are cleaned like any photo and kept in the private collection `proof`, with no size and no URL.
    - Only the admins who decide claims (`Decide:PlaceClaim`) open the proof, through a signed link for 5 minutes, each opening logged.
    - Approving (`ApprovePlaceClaim`) sets the place's owner, in the same transaction and under row locks; the place's status does not move. The other claims waiting on the same place are refused at once, each told why in their own language. Rejecting needs a reason. A claim is decided once. The claimant is told by a database notification.
    - **The proof is deleted 30 days after the decision** (`awez.places.claims.proof_kept_days`), rows and files; a claim still waiting keeps it. The decision stays on the claim and in the activity log, which also records the deletion. Deleting the account deletes its proof at once and withdraws its waiting claims; its own places lose their owner, as entry 72 decided, and can be claimed again.
    - `GET /api/v1/me/place-claims` lists a resident's own claims with their decisions (not in the brief; without it a resident could not see a refusal after dismissing the notification).
131. **One daily job deletes every kind of decided private image.** Task 009's `DeleteDecidedVerificationDocuments` became `App\Domains\Moderation\Jobs\DeleteDecidedDocuments`: it runs every Action tagged `DeletesDecidedDocuments` (Services' `DeleteVerificationDocuments`, Places' `DeleteClaimProofs`), each registered by its own domain's provider. One that fails does not stop the others; the job then fails and the next day's run tries again. Same schedule (03:30 UTC), same queue (`media`).
132. **الأماكن in the panel.**
    - Under المحتوى: status tabs; filters by category (a parent includes its subcategories), district, has an owner, open now; a place's page with its pictures, the place's numbers (not masked: they are public), the week's hours, the exact pin, the owner (their own number masked; "show number" logged), the status history and the moves allowed now.
    - **Data entry adds places** (`AddPlace`): no owner, waiting for review like any place (invariant 9). Data entry cannot approve; moderators can.
    - **The team edits a place only while nobody owns it** (**Review, approved by the owner (entry 156)**): its details (`EditUnownedPlace`, which keeps the status and logs what changed, never a number in full), its week of hours in one editor (a list of shifts under each weekday), its items and its offers (relation managers on the edit page, through the same Actions the API uses, the offers' limit included). Once a place has an owner, its details are the owner's, as entry 117 says of residents' text: the edit page closes and a moderator who wants a change rejects or takes down with a reason. A super admin is held to this too.
    - **Bulk approve** in المراجعة (the brief, for the first 100 places): select rows, approve, and each record goes through its own Action, so there is one activity entry and one notification per record. A row someone reviewed meanwhile is skipped and counted. It is offered for every kind of the queue, not places alone (**Review, approved by the owner (entry 156)**), and not on the dashboard's five rows.
    - **طلبات الملكية** is its own screen under المحتوى, with a badge counting the claims waiting, oldest first: the proof through signed links, approve, and reject with a listed reason (unclear proof, proof of another place, not the owner) or free text.
    - The kind **الأماكن** is registered in المراجعة; a place with no owner is flagged there.
    - Permissions (**Review, approved by the owner (entry 156)**): moderators hold `ViewAny`, `View`, `Approve`, `Reject:Place` and all of `PlaceClaim` (`ViewAny`, `View`, `Decide`); data entry holds `ViewAny`, `View`, `Create`, `Update:Place`; sales holds none; super admins all, with `View:PlaceSettings`. The sidebar says الأماكن, as the brief does; the approved design says المطاعم والمحلات (OPEN_QUESTIONS 15).
    - Not built: reordering items in the panel (the API reorders; the panel adds them last).
133. **Demo places** have a drawn logo, a cover and two photos of a shop front through the real path, the hours they had (one pharmacy open 24 hours and the others until 03:00, restaurants past midnight, shops with a midday break, workshops closed on Friday), menus under headings, one or two running offers each, and three waiting claims with a drawn register as proof.


## Step 2.5 (task 011)

134. **More of what the first three kinds copied is shared now**, as the brief asks ("improve the shared piece rather than copy"). Each piece is written once and the earlier kinds use it; their behaviour is unchanged.
    - **The limits on an account's listings:** `EnforceListingLimits` (Moderation): the account's row locked, the listings that are not closed counted against one limit and the ones created in the last 24 hours against the other. Real estate's two exceptions moved with it (`Moderation\Exceptions\TooManyActiveListings`, `TooManyNewListings`); their error codes and messages are the same. Each kind has its own two numbers and its own count: a property is not counted against the items' limit.
    - **A view:** `CountContentView` (Moderation) holds task 008's rule (entry 113) for any kind with a `views_count`. The cache key starts with the kind's short name, so a property's key is what it was.
    - **Reject reasons a kind can extend:** `ReasonList` (pure) builds a form's options and the sentence the owner reads from enum cases that implement `ListedReason`; `ReasonList::common()` is the list every kind had, and `with()` adds a kind's own before "other". A review kind and a record's page each name their list (`rejectionReasons()`), the common one unless they say otherwise. `ListsReasons` now delegates to it.
    - **An admin's look at an owner's number:** `RevealContentOwnerPhone` (Moderation) replaces the craftsmen's and the places' copies, and `ModeratesRecord::revealOwnerPhoneAction()` replaces the button each page built. Real estate keeps its own Action: a brokered property's number is its agreement's.
    - **Saving settings:** `SaveSettings` (Identity) writes only the values that changed and logs them; `UpdateMediaSettings`, `UpdateRealEstateSettings` and `UpdatePlaceSettings` call it, as `UpdateMarketplaceSettings` does.
    - **"Near me" in a list's query:** `NearRules` (the rules of `lat`, `lng` and `radius_m`, the point and the radius), used by the three lists.
135. **Found on the way: the second page of a list ordered by price failed** (500) for properties, since task 008. A cursor is built from the last row's attributes, and `price` reads as a `Money` object, which the next page's query could not compare with a bigint. No test asked for a second page by price. Fixed for both kinds by one piece: `SortsByMoney::withMinorUnits()` selects the amount again as a plain number (`price_minor`), and the list orders by that from a subquery, as `nearest` orders by its distance. PostgreSQL still reads the order from the price index (a test reads the plan of the list's own query). A test written first failed for properties, then passed.
136. **Used items in the API** (`/api/v1/used-items`, `/api/v1/me/used-items`, `/api/v1/marketplace/options`).
    - Selling needs a confirmed number, as every listing does (entry 112). An item is created as a draft, or sent to review with `submit: true`, like the other three kinds (entry 129).
    - An item has a category and a condition (the enums of step 1.3a), a title, a description, a price in pounds, `negotiable`, a district, and up to 10 photos (`MediaSettings::used_item_photos`). Its status, its seller and its view count are never taken from a resident.
    - **The pin is optional** (**Review, approved by the owner (entry 156)**). The column was nullable since step 1.3a, and a district is enough to sell a chair. An item without a pin has `location: null`, is never returned by a "near" query, and the app can still list it by district. On edit, `lat` and `lng` sent as null remove the pin. A pin, when there is one, is public rounded to about 100 m (entry 109), since it is usually a home.
    - **Edits** (the brief's rule): the price and `negotiable` keep a published item public, as removing or reordering photos does. Anything else, or a new photo, sends it back to review.
    - **Sold is the only sale ending.** `POST /used-items/{id}/sold` is there; there is no `rented` route, and the machine never offers `mark_rented` for an item. A sold item leaves the public list for good and stays in `me/used-items`.
    - **A sold or archived item is history.** Nothing of it changes by any route: no field, no photo added, removed or reordered (`not_editable`, 409, before any file is touched), no move by its seller or a moderator (`action_not_allowed`, 409), no number given (404). There is no other route that reaches an item's photos. Tests cover each; the same test was added for properties, which already behaved so.
    - **Limits** (`MarketplaceSettings`, on إعدادات المستعمل): 20 items that are not sold or archived (drafts and rejected ones count) and 10 created in the last 24 hours, by the shared rule of entry 134.
    - **The public list** reads published items only, 20 a page by cursor. Filters: `category[]` (several), `condition` (one), `price_min` and `price_max` in pounds through `Money`, `negotiable`, `district_id` (one, as for craftsmen and places), `lat`/`lng`/`radius_m`. Sorts: `newest` (default), `price_asc`, `price_desc`, `nearest` (needs a point and adds `distance_m`). Partial indexes on published rows serve the sorts and the filters (`id`; `price, id`; `category, id`; `condition, id`; `negotiable, id`), beside the existing `district_id` and GiST `location`.
    - **The seller** is shown as a name, a picture, since when, and whether their number is confirmed. No answer carries their account id, email or number: the number comes from `POST /used-items/{id}/contact`, the shared reveal in the shared budget of 30 an hour (entry 123). A test searches every public answer for them.
    - A view is counted by the shared rule (entry 113).
    - **The options** carry the categories and the conditions with both labels and a Lucide icon each (set in the enums), the districts, and the prohibited items. Cached until a district or the marketplace's settings change.
137. **Prohibited items** (the brief; no automatic detection).
    - A list an admin keeps in `MarketplaceSettings::prohibited_items`: each entry an Arabic and an English name, in the admin's order; at first weapons, medicines, animals, counterfeit goods.
    - Residents read it in the options. Moderators give it as a reject reason: "prohibited item" names the whole list in the seller's language ("الحاجة دي ممنوع بيعها هنا. الممنوع: أسلحة، أدوية، حيوانات، بضاعة مقلدة."), and the moderator's own words follow (**Review, approved by the owner (entry 156)**: one reason that names the list, not one reason per entry, so the seller always sees all of what is not allowed).
    - The other two reasons of the brief: not second-hand (a shop's stock), and a service, not an item.
138. **المستعمل in the panel.**
    - Under المحتوى, read-only: status tabs; filters by category (several), condition, district and negotiable; an item's page with its photos, details, pin, the seller (number masked; "show number" for those allowed any account's number, logged), the status history and the moves allowed now. Admins do not write a resident's item (entry 117).
    - The kind **المستعمل** is registered in المراجعة with its price and its reject reasons; bulk approve works for it as for every kind (entry 132).
    - **إعدادات المستعمل**: the two limits and the prohibited list, saved through `UpdateMarketplaceSettings`, logged.
    - Permissions (**Review, approved by the owner (entry 156)**): moderators hold `ViewAny`, `View`, `Approve`, `Reject:UsedItem`; data entry holds `ViewAny` and `View`, as for craftsmen; sales holds none; super admins all, with `View:MarketplaceSettings`.
139. **Demo used items** have two drawn photos each (the thing on a table against a wall, coloured by its category) through the real path.

## Step 2.6 (task 012)

The owner's two decisions of entry 39 are carried out here. Decisions marked **Review, approved by the owner (entry 156)** were taken while the owner was away (`docs/tasks/RUN-008-013.md`).

140. **Search goes through Laravel Scout, with an engine of our own: `pgtrgm`.**
    - `laravel/scout` 11.11 is added (named in `CLAUDE.md`). `SCOUT_DRIVER` chooses the engine; `pgtrgm` is the default and is `App\Support\Search\TrigramEngine`. It keeps no index beside the database, so nothing is queued or imported.
    - Every text search of the app asks Scout through one class, `TextSearch` (invariant 6). It asks for the keys of the best matches and their total, which every Scout engine answers.
    - **Who may be found** is said twice by each model: `shouldBeSearchable()`, which an engine with an index of its own uses to keep rows out of the index, and `LimitsSearch`, the same rule as a query, which our engine adds to every search. A test builds rows in every status and checks the two agree, for all seven models.
    - **Several words** (**Review, approved by the owner (entry 156)**). The rows found are those that match the most words of the term: all of them when any row does, else the next best. "شقه ايجار" finds apartments for rent, not every apartment and every rent; "شقه فاخره" still finds apartments when nobody wrote فاخرة. They are ranked by the sum of the words' similarities. The other ways: every word must match (a word nobody wrote empties the result), or any word matches (adding a word widens the result).
    - **Equal matches** come in the list's own default order: the best rated craftsmen first, the newest of everything else first.
    - **Lists keep their own queries.** With `q`, a list asks Scout for the best matches among the rows its filters allow, 500 at most (`awez.search.max_hits`, **Review, approved by the owner (entry 156)**), then reads those rows with the query it always had, in the order asked (`relevance` is the place among the hits). So filters, sorts and cursor pages are the same with any engine. A term that matches more than 500 rows after the filters shows its best 500: nobody pages past 25 pages of a search, and a list of everything is the list without `q`.
    - **Another engine.** A test runs the four lists and `/search` through Scout's `collection` engine. Moving to Meilisearch is configuration and an import. One thing changes then: an engine with its own index does not see our filters when it answers keys, so the filters would narrow the best 500 of the term, not the whole table, until the filter columns are added to the index (`toSearchableArray` and Meilisearch's filterable attributes): about half a day, when that move is decided.
141. **The engine compares what was typed with the words it knows, not with every row's text** (**Review, approved by the owner (entry 156)**: it departs from the letter of the brief and of entry 38, and keeps their meaning).
    - **The brief's way was built first and measured**: each word of the term against each row's `search_text` with `strict_word_similarity` and the `%>>` operator, on the GIN trigram index. On the brief's own scale (20,000 properties, 5,000 places, 5,000 craftsmen, 10,000 used items) one search of everything took 5 seconds for "شقه ايجار" and 12 seconds for "بيتزا", and a list of properties with `q` took 1.5 to 6 seconds. The numbers are in report 012.
    - **Why.** pg_trgm compares a word with a text in time that grows with the text's length (about 0.2 ms for a 200-letter text on this stack), and at 0.25 its index can narrow a short word only to "rows that share one or two trigrams with it", which is most rows. Every one of those rows is then compared. Pricing the operator (entry 142) makes the planner use the index; it cannot make the index narrow.
    - **What is done instead.** A table, `search_words`, holds every distinct word of every `search_text` (a few thousand short words; `SearchVocabulary`). A search first asks which known words are like each typed word, with the same measure and the same threshold (`similarity()` of two words is what `strict_word_similarity()` gives for a word against a one-word text: a test checks it). It then finds the rows that hold one of those words, by a pattern the GIN trigram index of `search_text` answers, and ranks each row by the nearest word it holds. The same searches now take 0.3 to 1 second for everything and 0.2 to 0.5 for a list, of which about 0.2 is the list itself.
    - **What differs for a resident:** nothing in what matches, with one exception. `strict_word_similarity` could also match a term against two neighbouring words of a text read as one (`ابوعلي` against `ابو علي`); the words table compares word with word only.
    - **A typed word stands for at most 10 known words** (`awez.search.word_forms`), the nearest first.
    - **Words far apart in length must be half alike** (**Review, approved by the owner (entry 156)**). At the plain threshold a long word matched every short word that begins like it: `بيتزا` found `بيع` and `بيت` (0.25 and 0.43), so "pizza" found every house for sale. Two words whose lengths differ by two letters or more now match only at 0.5 or more (`موبايلات` still finds `موبايل`, 0.6). A missing letter, an extra letter and a swap keep the lengths within one, so the typos measured in step 1.2 (entry 38) are found as before. The same rule is applied to the names of trades, categories and districts. This is entry 39's reasoning one step on: there, two-letter words matched everything; here, three-letter ones did.
    - **The table of words follows the texts**: a text's words are added when it is written (sorted, in the save's own transaction, so two writers never wait on each other in a circle). A word stays after the last row that held it is gone, and then finds nothing; the weekly refill (entry 143) forgets such words.
    - **The threshold** is pg_trgm's own setting behind `%`. The engine sets it for its search's own short transaction, so it never leaks to another query of the connection and works behind a connection pooler.
    - The other way: keep the brief's comparison as it was built (it is in this branch's history) and accept search in seconds beyond a few thousand rows a table, or move to Meilisearch now.
142. **The trigram operator is priced at its real cost** (the owner's decision of entry 39), **though the engine no longer needs it** (**Review, approved by the owner (entry 156)**).
    - The migration sets `COST 100` on `strict_word_similarity_op(text, text)` and `strict_word_similarity_commutator_op(text, text)`, the functions behind `<<%` and `%>>`; `down()` sets 1, pg_trgm's own value. It needs the extension's owner, which we are on our own PostgreSQL.
    - Measured with the brief's way of comparing (entry 141): before it, the planner read the whole table for six of nine searches; after it, it used the trigram index for all nine. So the decision does what it was taken for.
    - The engine as it is now does not use those operators, so its plans are the same before and after. The migration is kept because the owner decided it and it is right for any query that does use them. Dropping it is deleting one file.
    - **Rows just written wait in a GIN index's pending list** until autovacuum files them, and the planner prices a search through that list as a scan. After a large import, `VACUUM` the table (or wait for autovacuum) before judging a plan.
143. **What `search_text` holds** (the owner's decision of entry 39, and three additions).
    - **Words under three letters are left out**, of the text and of the term (`SearchText`, `SearchTerm`). A term with nothing left finds nothing and answers a hint (`meta.search.hint` in a list, `hint` in `/search`): "اكتب كلمة من ٣ حروف أو أكتر."
    - **Punctuation is left out** (**Review, approved by the owner (entry 156)**): a comma stuck to a word made it another word. Digits follow the rule of every word: `140` stays, `12` goes.
    - **Each word is stored once** (**Review, approved by the owner (entry 156)**): words are compared one by one, so a repeated word adds only length.
    - **A word is stored and compared without the article** (**Review, approved by the owner (entry 156)**): `للإيجار` as `ايجار`, `الشقة` as `شقه`, after `ال`, `لل`, `وال`, `بال`, `فال`, `كال`, when three letters or more are left (`الحي` stays). With the article, a typo of `ايجار` did not find `للإيجار`, and every word with the article looked a little like every other (`ايجار` found `النجار`). A lone `و` ("and") written onto a word is not cut: too many words begin with that letter (`واسعة`, `ورشة`), so `وسباكة` is found by `سباكة`, not by `سباك`.
    - **A craftsman is found by the names of their trades, a place by its category's names (and the category above it) and by its items' names**, in Arabic and English. Items are public as soon as their owner writes them (entry 128), so their names add nothing private. The text follows: `SetProviderTrades`, an item saved or deleted, a place's category changed, and a trade or a category renamed by an admin (`SyncSearchTextOfTrade`, `SyncSearchTextOfPlaceCategory`, at once, a chunk at a time).
    - The text is not a change of its own: it is written without touching `updated_at`, and an edit is never sent to review because of it.
    - **Existing rows:** `awez:refill-search-text` recomputes every row of the seven tables, 500 at a time, writes only the rows whose text differs, learns every text's words and forgets the words no row holds any more. It can be run again or resumed. A migration runs it once, and the scheduler runs it weekly (Sunday 04:15 UTC), which puts right whatever a missed hook left behind. Its `down()` does nothing: the earlier text was the same words plus the short ones, and the earlier code writes it again when a row is saved. The time it takes is in report 012.
    - `search_alerts.search_text` (alerts are not built yet) is left as it was.
144. **`GET /api/v1/search` and `GET /api/v1/search/suggest`.**
    - `/search` answers seven groups, each with `total` and `items`: `trades`, `place_categories` and `districts` (as the options show them), then `properties`, `providers`, `places` and `used_items`, the best 5 of each (`awez.search.top_per_area`), each row exactly as its own list shows it. So nothing appears in search that the lists do not already show.
    - **Requests, guide entries and news are searchable models but are not in `/search` yet** (**Review, approved by the owner (entry 156)**): they have no public endpoint to show them. Requests join with step 2.7, the guide with its own step.
    - **Names are matched in memory**, from the options each domain already keeps in the cache: by the whole word, by its beginning (while typing), without the article, or by a near spelling, with the same similarity measure in PHP (`TrigramSimilarity`, checked against pg_trgm's numbers). `/search` asks any word of the term to match a name; suggestions ask every word typed to match.
    - **Suggestions** (two letters and up, 8 lines): names first, then terms people search. A term is offered only once it was counted 3 times in the last 30 days (entry 145: once a day per searcher) and its last search found something (**Review, approved by the owner (entry 156)**): one person's odd search is not shown to everyone, and a term that finds nothing is not suggested. **And every word of the term must be a word some content holds** (`search_words`; added by the second review, **Review, approved by the owner (entry 156)**): searched terms are text residents wrote that no admin reviewed, a term with one matching word finds something whatever its other words say, and one searcher counts again each day, so the counts alone let anyone write a line of their own into what everyone is offered. The cost: a popular term with a word no listing uses is not suggested. What is left open: the words of unpublished content are known too, so someone who writes a word into their own draft and searches it on three days could still have it offered; closing that needs the vocabulary to follow publication, or an admin's approval of suggested terms. Since step 2.7 the gap is wider: a request is not reviewed and its body's words become known words at once, so a resident can make any word known by writing a request (found by the second review of task 013; OPEN_QUESTIONS). The terms are cached for 15 minutes; the names follow the options' caches, which go when an admin saves a trade, a category or a district.
    - Suggestions have a rate limit of their own (120 a minute for an account, 600 for an address), apart from the API's: they are asked at typing speed.
    - A term is shown as it was compared: `شقه ايجار`, not `شقة للإيجار`.
145. **What people searched for** (`search_terms`; the brief).
    - One row per normalized term, area (`all`, `properties`, `providers`, `places`, `used_items`) and UTC day: how many searchers, and what the day's last search found. A term is counted once a day per searcher, an account or a guest's IP address, as a view is (entry 113), so the number says how many people looked for a thing, not how often one of them tried. `/search` counts once, with how much content it found: a term that names a trade but finds no craftsman counts as finding nothing, which is what the owner needs to see. A list counts its first page only.
    - **Privacy** (the brief asks to record it): the table has no account, no IP address and no device; a signed-in search is stored exactly as a guest's. Telling one searcher from another leaves one cache key for a day, a hash of the area, the term, the searcher and the day keyed with the app's key: it shows neither who nor what. A term that holds seven digits or more in a row, spaced or not, is not stored at all (**Review, approved by the owner (entry 156)**): it may be a phone number or an ID someone typed.
    - Counting never fails a search: an error while counting is reported and the search answers.
    - Rows older than 180 days are deleted by a daily job (`PruneSearchedTerms`, 03:45 UTC).
    - **اللي الناس دورت عليه** in the panel, under النشاط (**Review, approved by the owner (entry 156)**: the approved design lists no such page; النشاط is what residents do). A row is a term in an area over a week (Saturday to Friday): terms that found nothing first, then the most searched; filters by week (12 back), area, and found or not. Read only, behind `View:SearchedTerms`, held by super admins and data entry, as the brief says.

## Step 2.7 (task 013)

Decisions marked **Review, approved by the owner (entry 156)** were taken while the owner was away (`docs/tasks/RUN-008-013.md`).

146. **Who reads a request** (changes entry 46 for requests; **Review, approved by the owner (entry 156)**).
    - Entry 46 said "open requests to everyone". The brief of this step says a craftsman who was not matched must not read a services request. So: a request of a **matched area** (services, places, real estate) is read by its owner, and, while it is open, by the accounts it was matched to. A request of a **public area** (marketplace, other) is read by every signed-in resident while it is open. A guest reads none. To anyone else a request answers 404, so its id says nothing.
    - Closed or expired: the owner only. A craftsman who replied loses the request when it closes; there is no "requests I replied to" list yet. The other way: keep it readable to whoever replied; it costs one more branch in the policy and a list endpoint.
    - A reader who is not the owner sees the request, the requester's public profile fields (name, picture, member since), an approximate pin (`LocationFields`), and their own reply. They do not see how many replied (`replies_count` is the owner's), nor anyone else's reply.
    - No request or reply answer carries a phone number, an email or an account id: a test reads every endpoint's answer for them.
147. **Who is told of a request** (`MatchRequest`; `request_matches`).
    - One row per request and account (a unique key), with why (`provider`, `place`, `property`), when it was matched, when it was notified and when the account first saw it. The matching is one `INSERT ... SELECT ... ON CONFLICT DO NOTHING`; PostGIS measures (`ST_DWithin`); no PHP loop over candidates.
    - **Services**: published craftsmen of the trade (any of their trades, not only the primary) whose own service radius reaches the request's point. The point is the pin, else the district's centre.
    - **A district without a centre** (**Review, approved by the owner (entry 156)**; every demo district, OPEN_QUESTIONS 3): the craftsmen based in that district are told. Without this rule a request with a district and no pin would reach nobody today. Once centres are entered the radius rule applies by itself.
    - **Places**: owners of published places of the category or its subcategories, in the request's district or within `match_radius_km` (5) of its point. A place nobody owns has nobody to tell.
    - **Real estate**: owners of published properties the platform does not broker, in the district or within the same distance, of the purpose the text names. A brokered property's owner is never sent a buyer: that deal is the platform's. The sales team reads these requests in the panel.
    - **The purpose is read from the text** (`PurposeInBody`; **Review, approved by the owner (entry 156)**): stems of renting (`ايجار`, `استاجر`, `تاجير`…) and of buying (`بيع`, `شراء`, `اشتري`, `تمليك`…) at the start of a word. A request that says neither, or both, goes to owners of either purpose. The kind of property (apartment, shop) is not read: an owner of an office for rent is told of "an apartment for rent". The other way: a `purpose` field on the request; it is one more thing to fill and the brief says "if the body says it".
    - **Marketplace and other**: nobody is told. They are the public feed.
    - The request's owner, suspended accounts and deleted accounts are never matched. An account with two places that match is told once.
    - **A request with only a pin** takes the city whose centre is nearest (`requests.city_id` is required).
148. **Telling each match exactly once** (invariant 7).
    - `MatchRequestToAdvertisers` takes the request's id (and how wide), is unique per request and width, and is dispatched after the request is committed. Running it again inserts only new accounts.
    - A match is **claimed before it is notified** (`notified_at` is set by an `UPDATE ... WHERE notified_at IS NULL`, and only the run that changed the row goes on), then the notification is written. Two runs at once cannot both claim a row. The cost (**Review, approved by the owner (entry 156)**): if the process dies between the claim and the write, that account is not told (it still finds the request in `GET /requests/for-me`). The other way, notify then mark, tells someone twice in the same crash. Not twice is what invariant 7 asks.
    - A request closed or expired before the job runs is matched to nobody.
    - `ExpireRequests` runs hourly, takes no id, is unique, and is one `UPDATE` of the open requests whose time has passed. A request past its time reads as expired at once, before the job runs (entry 46).
149. **The text filter** (`ContactFilter`, rule `NoContactDetails`; **Review, approved by the owner (entry 156)**).
    - It refuses a phone number or a link in a request's or a reply's `body`, with an Arabic message that says where contact happens.
    - **A phone number** is: ten digits or more starting with a zero, a mobile without its zero (`1[0125]` and eight digits), any eleven digits in a row, or a plus and ten digits. Digits of any script are read as digits (ASCII, Eastern Arabic, Persian), and digits written apart are joined across up to three separators (spaces, dashes, dots, brackets, a tatweel, invisible marks): `010 1234 5678`, `٠١٠-١٢٣٤-٥٦٧٨`, `0 1 0 1 2 3 …`.
    - **A link** is `http://`, `https://`, `www.`, or a name ending in a known ending (`.com`, `.net`, `.org`, `.eg`, `.me`, `.io`, …). An email is refused as a link.
    - **Not refused**: a price (`4500 جنيه`, `1,250,000`), a year, a short number (`19123`), sizes (`3 غرف 120 متر`).
    - **Known gaps**: numbers spelled in words, digits hidden between letters (`صفر واحد صفر`, `0١0 then letters`), and "dot com" written out. Reports handle those. A long number that is not a phone (an order number of eleven digits) is refused too.
    - It runs in the Form Requests only. An admin's text (closing reasons, the platform's answer) is not filtered.
    - There is no review before a request shows (entry 46 and the brief). The limits are settings: 3 open requests per account, 5 new a day, checked under a lock on the account.
150. **Replies** (the brief; entry 46).
    - One reply per account per request, enforced by a unique key. A second `POST` answers 409 `already_replied`; the reply is changed with `PATCH /requests/{id}/replies/{reply}` while the request is open (**Review, approved by the owner (entry 156)**: the brief says "editable", it names no endpoint).
    - The owner cannot reply to their own request. Replying needs no confirmed phone: the replier is reached through their profile.
    - A reply shows its writer's public profile fields and, when they have one, their published craftsman profile and their published places (id and name), so the resident can open them. Contact goes through the profile's own contact, or chat (step 2.8).
    - The owner is notified of each new reply, not of an edit. `replies_count` is kept by the Action, under a lock on the request.
    - `views_count`: a matched account counts once, the first time `GET /requests/for-me` shows it the request. For a public request, an account counts once through a cache key that lives as long as the request (**Review, approved by the owner (entry 156)**: there is no table of who saw a public request).
151. **Requests and search** (the launcher asked; **Review, approved by the owner (entry 156)**).
    - **Requests stay out of `GET /search`.** A services request is private to the accounts it was matched to, and `/search` is open to guests. Showing only the public areas there would put residents' unreviewed text on the home screen's search, beside moderated content.
    - **`GET /requests/open` takes `q`** instead: the same engine (Scout, `SearchForList`), over the open requests of the public areas only, for signed-in residents. A test searches a word that only a services request holds and finds nothing. Searches there are counted under a new area, `requests`, on اللي الناس دورت عليه.
    - The other way: add a `requests` group to `/search` for signed-in callers. It costs a second shape of `/search` (guest and signed in) and the same privacy tests again.
152. **Requests in the panel.**
    - **الطلبات** under النشاط, behind `ViewAny:ServiceRequest` (moderators and super admins): every request, with who it was sent to and why, and its replies. The requester's number is masked there; the full number stays on the account's page for the roles allowed.
    - **Closing** needs a reason (`Close:ServiceRequest`): a listed one (abuse, repeated or an advert, not a request, contact details) or the admin's words. It is written to the admin log with who and why, and the owner is told the reason in their own language (**Review, approved by the owner (entry 156)**: the list of reasons).
    - **The sales team** holds `ViewRealEstate:ServiceRequest` and `AnswerAsPlatform:ServiceRequest`: their list holds real-estate requests only, any other request answers 404 to them. **"In their district" is the district filter** (**Review, approved by the owner (entry 156)**): an admin has no district of their own. The other way: a district per sales account; it needs a column and a screen.
    - **The platform's answer** is a reply by the platform account, so the resident reads it under the platform's name. The admin who wrote it is in the admin log; the text is not. A second answer replaces the first. It is not filtered, so sales may leave the office's number (**Review, approved by the owner (entry 156)**).
    - **طلبات من غير رد** on the dashboard: open requests older than an hour with no reply, oldest first, for the admins who may run the matching again (`Rematch:ServiceRequest`). The button runs the matching at **twice the radius**: twice each craftsman's own radius, and twice `match_radius_km` (**Review, approved by the owner (entry 156)**: the brief says "twice the default"; craftsmen have no default radius, each has their own). Accounts already told are not told again. Requests of the public areas appear in the list but have no such button: everyone already sees them.
    - **إعدادات الطلبات** behind `View:RequestSettings` (super admins): days a request stays open (7), open requests per account (3), new requests a day (5), the distance around a request (5 km). A new duration applies to requests written afterwards.
153. **Smaller points of step 2.7.**
    - `requests.closed_at` is new: when the owner or an admin closed it. Expiry does not set it; `expires_at` says when.
    - Existing data: the migration removes a second reply by the same account to the same request (keeping the first) before it adds the unique key, and corrects `replies_count`. There are none in production; the demo data had some.
    - A deleted account's matches are removed, and its requests with replies are closed with `closed_at` set (entry 70's rule, unchanged otherwise).
    - Demo requests are matched by the real `MatchRequest`, and answered by accounts they were matched to. One in five is left unanswered for the dashboard.
    - Not built, on purpose: an options endpoint for requests (the app uses the trades and categories it already has), and a list of "requests I replied to".
154. **After the run of tasks 008 to 013: what trying everything by hand found** (the owner asked for it).
    - **`GET /api/v1/me/replies`** is built now (entry 153 left it out): the requests an account replied to, in every status, newest request first, each with the account's own reply and nobody else's. A replier keeps reading a request they answered after it closed or expired, as its owner does (**Review**: the other way is open requests only, and then a replier loses the thread once the resident closes it).
    - **A request's page in the panel** failed (500) for any request told to two accounts or more, or answered by two or more, and after every button on such a page: the page named each account without loading it. The tests only opened requests with one of each. It loads them on every round trip now, and a test opens a request with three of each and presses a button.
    - **A cursor from another order of a list** (the app changes the sort and keeps the cursor) crashed with 500. It answers 422 on `cursor` now, for every list (`ForeignCursor`, mapped once in `bootstrap/app.php`).
    - **An edit with half a pin** (`lat` without `lng`, or the other way) moved a property or a place to longitude 0 and sent it back to review. It is refused now (422), as craftsmen and used items already did.
    - **`POST /requests` with `area` as a list** crashed with 500; it is a validation error now.
    - **NUL bytes** are removed from every string a client sends (`StripNullBytes`): PostgreSQL cut a title at the first one, after it had passed its minimum length.
    - **Demo accounts have confirmed numbers** now. They had none, so "show number" failed on every demo listing, a state the API cannot produce.
155. **The owner's two decisions after the verification** (2026-12-07).
    - **An account without a confirmed number only reads.** Adding a listing, a request or a claim already asked for the number. Now so do "show number" on a property, a craftsman and a used item, answering a request and editing an answer, and uploading a photo (`EnsurePhoneIsConfirmed` on those routes): 403 `phone_required`. Reading, the account's own profile, its picture, its device token and the phone confirmation itself stay open. The check runs before the rate limit, so a refused call spends nothing.
    - **An admin confirms a number by hand** on the account's page (تأكيد الرقم, `ConfirmPhone:User`: super admins and moderators), for a resident the code does not reach. It needs the number and a reason, refuses a number another account holds, and is offered only for an active account with no number. The admin log says who, when and why, never the number. Roles are seeded again to receive the permission.
    - **Suggested search terms** are not changed here: the owner then answered that suggestions come from names only (the run of tasks 014 to 021), which task 014 builds. OPEN_QUESTIONS 29 stays open until then.
156. **The owner's answers to the run of tasks 008 to 013** (2026-12-07, `docs/tasks/RUN-014-021.md`). The numbers are the rows of the table in `docs/reports/RUN-008-013.md`.
    - **Approved as done:** rows 1 to 14, 16 to 28 and 30 to 40 (entries 119 to 124, 128 to 130, 132, 134, 136 to 138, 140 to 143, 145 to 152, and the parts of 144 that are not about suggested terms), and the changes that run made to `CLAUDE.md`. Invariant 4 keeps its wording.
    - **Row 15:** the sidebar says **المطاعم والمحلات**, as the approved design does. Done in `lang/ar/admin.php`.
    - **Row 29 (suggested terms):** suggestions come **only from names**: trades, categories of places, districts, and the names of published places and craftsmen (`PublishedNames`, read through each domain's own Action and kept in the cache for 10 minutes, 2,000 of each kind at most). What residents searched for is never offered to others; `search_terms` still feeds اللي الناس دورت عليه. This replaces the rule of entry 144 and closes OPEN_QUESTIONS 29. The `term` type left `GET /search/suggest`; `place` and `provider` joined it, each with the id of its page. No app is published yet, so this is not a breaking change for anyone (invariant 10). **Review:** a place or a craftsman approved now is offered up to 10 minutes later (the list is not emptied on approval, to keep Search out of the other domains' events); a used item's or a property's title is not a name and is not offered.
    - **OPEN_QUESTIONS 11** (reopening an archived craftsman's profile): no, as done.
    - Still waiting on the owner: the districts and their centres, the commission rate, the prices of featured listings, hospitals and transport, the Google and Apple client ids, the app's digits.
157. **Step 2.9: reports, blocking and favorites** (task 014). **Review.**
    - **What can be reported** is described by each domain (`ReportableKind`, registered in `ModerationServiceProvider`): a property, a craftsman, a place, a used item, a request, a reply and an account. Moderation never writes another domain's table: hiding, restoring and acting go through the kind, which calls that domain's own Action (take down, `CloseRequestAsAdmin`, `HideReply`, `SuspendUser`). Messages and reviews join with their steps; the schema's `CHECK` already names them.
    - **Only what the reporter can see now, never their own.** A reply is read only by its writer and the request's owner, so in practice only the owner reports it: one reporter can never reach the three reports that hide automatically, and a reply is hidden by a moderator. Alternative: hide a reply on its first report. Not done: one angry owner would silence every answer.
    - **Automatic hiding counts different accounts with confirmed numbers and open reports** (`hide_after_reports`, 3), for requests and replies only. A hidden request leaves the feeds, the matching and the search, refuses new replies, and its owner still reads it marked `hidden`; "nothing wrong" shows it again. A hidden reply leaves the owner's view and `replies_count`.
    - **A decision covers the item, not one report**: every open report of it is closed in one transaction, with one admin log entry on the item (who, why, how many reports), and each reporter gets the same "we looked at your report", whatever was done. Acting needs a reason, which is also what the item's owner reads where the item's own Action tells them. Suspending the owner from the queue is a tick that needs `Suspend:User`.
    - **One permission, `View:Reports`**, covers the queue and its decisions (moderators and super admins); `View:ReportSettings` the two limits (super admins). Alternative: a `Decide` permission of its own. Not done: nobody reads the queue without deciding it.
    - **Account ids are now in the API** where blocking and reporting need them: `id` in the public profile of an advertiser, a seller, a request's writer and a reply's writer, `user_id` on a craftsman, `owner_id` on a place. This reverses "never an account id" of step 2.7 for replies. A brokered property still shows the platform and no id (invariant 2; a test reads every answer).
    - **What a block does.** The blocked account's listings leave the blocker's lists and searches (one way); requests in the feeds are hidden both ways; the blocked account gets 404 on the blocker's requests and cannot answer them; its earlier replies leave the blocker's view but are not deleted; no number is given across a block, either way (`contact_unavailable`, the same answer as an account without a number, so the block is not revealed); `MatchRequest` skips the pair whoever blocked. A listing's own page still opens for the blocker by its link. Admins, the platform's account and accounts that are not active cannot be blocked. Blocks are deleted with the account.
    - **Known limit:** the totals of `GET /search` may still count a blocked account's hits (the block is applied to the rows returned), and the suggestions still name a blocked account's place or craftsman.
    - **Favorites** hold published items only; one that later leaves the public stays in the list as `available: false` with its title and without its details, so the resident understands and can remove it. At most 500 an account (`awez.favorites.per_account`, configuration, not a setting: it is a guard, not something to tune). `is_favorite` is filled by `FavoritesOf`, scoped to the request: one query per kind however long the page, no change to any list query.
    - **`GET /api/v1/me/replies` is now `GET /api/v1/me/request-replies`**, the name the brief gives it. A renamed route inside `/api/v1` (invariant 10): done because no app uses the API yet; from the first public version on, such a change needs a new version.
    - **Suggestions (entry 156, row 29)** read the published names of places and craftsmen from a cached list (10 minutes, at most 2,000 of each): a newly approved one is suggested up to 10 minutes later.
158. **Step 3.1: bookings** (task 015). **Review.**
    - **One endpoint and one Action for every move** (`POST /bookings/{booking}/{move}`, `MoveBooking`), not seven of each: a move is a name the state machine already knows, and seven controllers would differ in one word. `allowed_actions` lists the moves by the same names. Alternative: one endpoint per move, as the brief words it; the URLs are the same either way.
    - **A new time is not a status** (DECISIONS 60): `booking_events` got a `kind` (`status`, `rescheduled`) with the old and the new time, and `actor_role`, which says on whose behalf a step was made (resident, counterpart, platform, system). **The resident moving a confirmed booking sends it back to `requested`** (the machine gained `confirmed → requested` for the resident), so the other side accepts the new time or declines; **the counterpart or the platform moving it leaves it confirmed**, and the resident may cancel. Alternative: every new time needs the other side's yes. Not done: a craftsman running late would have to wait for an answer to tell the truth.
    - **The wait for an answer restarts** when a booking goes back to `requested`: the system declines 24 hours after the last step that left it asked for, or 2 hours before its time, whichever comes first (`decline_unanswered_after_hours`, `decline_unanswered_before_minutes`).
    - **Nobody is marked as not having come before the booking's time.** After it, the owner, the craftsman or the platform may.
    - **A viewing a day past its time is flagged, never completed** (`bookings.outcome_due_at`): a completed viewing is a step toward a commission, and only a person knows whether it took place. All confirmed viewings are flagged; the panel acts on the brokered ones, and an owner's own viewing waits for the owner (a reminder comes with notifications, step 3.4).
    - **Who cannot be booked answers like something that is not there** (404): a property or a craftsman that is not published, whose owner is not active, or with a block between the two, whoever blocked (DECISIONS 157). One's own listing answers 409 `action_not_allowed`.
    - **No phone number in a booking.** Each side reaches the other through "show number" on the property or the craftsman, which is counted and refused across a block; the resident's number is not given to the counterpart by the booking. For a brokered viewing the sales team may see the resident's number in the panel (`RevealResidentPhone:Booking`), logged without the number. Alternative: show both numbers once a booking is confirmed. Left for the owner (OPEN_QUESTIONS 33).
    - **Where to come is the resident's home**: exact, read by the resident always and by the craftsman only while the booking is confirmed, on the way, in progress or completed; hidden again if it is cancelled or declined; never shown in the panel.
    - **A booking's notes are not passed through the contact filter**: unlike a request, a booking is read by one known account, which the resident chose and can already call.
    - **The timeline names sides, not people**: the API says `resident`, `counterpart`, `platform` or `system`. Who of the staff answered a brokered viewing is in the panel and the admin log only.
    - **Limits are counted on bookings that are not over**: one per property or craftsman, five in all (settings). A visit needs an address in words, a pin, or both.
    - **Deleting an account ends its open bookings**: cancelled as the resident; declined or cancelled as the owner or the craftsman. A visit in progress is left: only the craftsman on site ends it. The rows stay (DECISIONS 72).
    - **Permissions:** moderators read every booking (`ViewAny`, `View`); the sales team reads brokered viewings only (`ViewBrokered`), runs them (`RunBrokered`) and may see the resident's number (`RevealResidentPhone`); `ViewAny:Lead` for sales and super admins; `View:BookingSettings` for super admins. Nobody in the panel moves a booking that has a counterpart.
    - **The leads chart counts weeks from Saturday on Cairo's clock**, in Cairo's days (a week with a clock change is not 168 hours), and leaves out corrections and the leads they void.

159. **Step 3.2: reviews and badges** (task 016). **Review.**
    - **Only a completed visit of a craftsman is reviewed**, as the brief says: a viewing is not, in this version. The table already accepts `property`.
    - **The days to review count from the moment the visit was completed**, kept in a new column `bookings.completed_at` (filled from the timeline for the bookings that existed), with a `CHECK` that it is set exactly when the status is `completed`.
    - **A review's words pass the contact filter** (no phone numbers, no links), like a request's: it is public and nobody reads it first. The brief does not ask for it. Alternative: no filter, and reports handle it.
    - **Reports alone never hide a review.** A moderator does. A review comes from a real booking, and three accounts hiding it would let a craftsman's friends bury every bad one. Alternative: hide at three reports, as for requests.
    - **A hidden review is out of the stars and the list; its writer still reads it, marked hidden, and may still edit it inside the hours.** The stars do not move while it is hidden; on restore it counts with what it says then. The craftsman cannot answer a hidden review.
    - **The craftsman's answer is not edited or deleted**, and an edit of the review after the answer leaves the answer as it was. Alternative: an edit removes the answer. Not done: 48 hours is short.
    - **The reviewer is a first name and an initial** ("منى إ."), with no picture and no account id. So a resident cannot block a reviewer from a review; they report the review.
    - **Editing is `PATCH /api/v1/reviews/{review}`**: the brief names no address for it.
    - **Quick reply needs at least 5 answered bookings** (`quick_reply_min_answers`, a setting): the brief gives no minimum, and one fast answer would earn the badge. A booking the system declined because nobody answered counts with its whole wait; one the resident cancelled first does not count; only the first answer of a booking counts.
    - **Earned badges are kept on the craftsman** (`providers.badges`, with the median answer time), refreshed when a number behind one changes (a booking answered, a job completed, a review written, edited, hidden or restored) and by a job every night, since the thresholds are settings. A changed setting shows the next morning. `verified` is read from its own column, never cached.
    - **All eight values are on one page, إعدادات التقييمات** (`ReviewsSettings`), though badges belong to craftsmen: one page for the owner instead of two.
    - **Permissions:** `ViewAny:Review` and `Hide:Review` for moderators and super admins; `View:ReviewSettings` for super admins.
    - **The demo profiles' made-up stars stay**, and each demo review that shows is added on top, so a demo craftsman's count is larger than the reviews listed under them.
160. **Step 3.4: push notifications** (task 017). **Review.**
    - **Search alerts are not in this task** (the brief says so): the tables wait.
    - **One base class, one stored shape.** Every notification extends `AppNotification` and stores `type`, `title`, `body`, `group`, `subject_id` and `route` beside the keys it already had. Nothing that was stored before is renamed or removed, so the app's contract only grows.
    - **The push is sent from the stored row, not from the class**: the job takes the notification's id, reads its title, body and route from the database, and claims it by setting `notifications.pushed_at` only while it is empty. A second run, or two workers, send nothing more. If the service cannot be reached the claim is given back and the job retries (4 tries). A device that fails alone (busy, quota) is not retried: the notification stays in the app's list.
    - **The push driver is ours** (`PushDriver`: `log`, `fcm`), chosen by `AWEZ_PUSH_DRIVER`, default `log`. The `fcm` driver builds the package's `FcmMessage` and sends it with the Firebase client the package brings, in calls of at most 500 devices; the package's own channel is not used as a `via()` channel, because it sends inside the request and knows nothing of the claim or of muted groups.
    - **The service account** is one of two environment names: `FIREBASE_CREDENTIALS` (a path or the JSON) or `FIREBASE_CREDENTIALS_BASE64`. `log` is not refused in production: it sends nothing, which is safe; the deploy guide says to set `fcm`.
    - **Five groups to mute**, the brief's four and `account` (the outcome of a report), kept as rows in `notification_mutes`: no row means push is on. News comes later. The database notification is always written.
    - **Who is told of a booking**: the side that did not make the change. The resident's moves go to the other side; the other side's and the platform's go to the resident; the system's go to both. A brokered viewing has no other side: the sales team reads the panel and is not pushed.
    - **A notification names what it is about by its public name only** (the property's title, the craftsman's name), never a person. So a brokered viewing's notification cannot lead to the owner (invariant 2), and a craftsman is told "a resident" reviewed them, not who.
    - **Routes are the app's screens**, decided here since the app does not exist yet: `/bookings/{id}`, `/requests/{id}`, `/properties/{id}`, `/providers/{id}`, `/places/{id}`, `/used-items/{id}`, `/reports/{id}`, `/me/provider` (verification), `/providers/{id}/reviews` (a review received). The app's router must know them; changing one is a breaking change for old app versions.
    - **`POST /me/notifications/read`** takes `ids` (at most 100) or `all: true` and answers the unread count. Ids that are not the caller's change nothing and are not an error.
    - **`unread_notifications` is in `GET /me`** (and in the sign-in answer, which uses the same resource): one count query.
    - **The `log` driver reports a token that starts with `invalid` as unknown**, so the deletion of dead tokens can be watched without Firebase.

161. **Steps 4.2 and 3.3: craftsman mode and the urgent craftsman** (task 018). **Review.**
    - **An urgent request is a booking with no craftsman yet**: `kind = service_visit`, `is_urgent`, `trade_id` set, `bookable_id` and `counterpart_id` empty. A CHECK allows that shape only while the booking is `requested`, `declined` or `cancelled_by_resident`; accepting an offer fills both in the same transaction as the move to `confirmed`. One table and one state machine for every booking, so everything after acceptance (on the way, start, complete, review) is the ordinary flow.
    - **One open urgent request per resident** is a unique partial index, not only a check in code; `urgent.requests_per_day` (3) counts the last 24 hours, cancelled ones included.
    - **Where a craftsman is now is kept apart from the profile's pin** (`current_location`, `current_location_at`) and is **forgotten when they stop being available**: we do not keep a history of where craftsmen were. Distance is measured from it. Whether the craftsman takes jobs at the resident's pin is still the profile's rule, as in the public list: the service radius around the profile's own pin must reach it.
    - **Being available** needs a published profile, a confirmed number and, while `urgent.require_verified` is on (the default), the verified badge. A profile that is paused, archived, taken down or rejected stops being available at once. Availability ends `availability_hours` (8) after it was last renewed; sending `available: true` again renews it and moves the pin.
    - **The first offer holds the rounds**: once one craftsman offers, nobody new is asked and the resident chooses; the craftsmen of that round can still answer inside their window. The other way (keep asking until there are three offers) wakes more craftsmen for a job most of them will lose.
    - **A round ends early when all of it said no**: the next craftsmen are asked at once, not at the window's end.
    - **A request nobody was chosen for closes `expire_minutes` (30) after it was made**, offers or not: the system declines it and the resident is told to write an ordinary request. "30 minutes" in the feature's name is this number.
    - **The window is strict**: an answer at the window's last moment is refused (`mayAnswer` is `<`), by the server's clock. A craftsman answers once; a second answer is refused, and so is any answer after the resident chose.
    - **The urgent push ignores muted groups** ("a job near you, answer in 3 minutes"). Only that one: "the job went to someone else", "the resident cancelled" and "you were chosen" follow the bookings group.
    - **Availability turned off mid-round counts as a no** to the jobs that craftsman has not answered, so the next are asked without waiting for the window. An offer already made stands: it is a promise, and the resident may still accept it.
    - **What the resident sees of an offer**: the craftsman's public name, rating, badges, minutes to arrive, the price or "after inspection", and the distance rounded to 100 m. Never where the craftsman is. The craftsman sees the trade, the note, the photos, the distance and the pin rounded to about 100 m; who asks and the exact pin come with the booking, once chosen.
    - **Photos of an urgent request** use the limit of ordinary requests' photos (3) and the shared upload path.
    - **Moderators read المستعجل** beside super admins (it is activity, like الحجوزات); إعدادات المستعجل is the super admin's. Both permissions are in `AdminPermissions`.
    - **Timing is driven twice**: a delayed job at each window's end, and a sweep every minute that asks `DispatchUrgentBooking` about every open urgent request. Either alone is enough; the action is idempotent under a row lock, so both running is harmless.

162. **Step 4.3b: phone confirmation on WhatsApp** (task 019). **Review.**
    - **The sender's number is the number confirmed.** With `whatsapp_inbound`, `POST /me/phone` may come with no `phone`: whatever Egyptian mobile sends the code on WhatsApp becomes the account's number (`phone_taken` still applies). With `phone` given, the code from another number is refused and counts as an attempt. The other way (always ask for the number first) adds a screen and proves nothing more.
    - **`POST /me/phone/confirm` never confirms a WhatsApp confirmation.** The app holds the code (it is in the link), so typing it back proves nothing about the number. It answers `verification_code_expired`.
    - **The code alone finds the confirmation**, so two open WhatsApp confirmations never share a code, and a number that sends 5 wrong codes in an hour is not matched again that hour, even with a right one. Someone who guessed another account's code could only put their own number on that account, which the account's owner replaces by confirming again; they gain no access.
    - **Only Egyptian mobiles**: a code from another country's number is not confirmed and gets no reply.
    - **The webhook stores before anything reads**: one row per message in `whatsapp_events`, unique by WhatsApp's message id; statuses of our own messages are not stored. The signature is checked on the raw body in the Form Request, in constant time; with no app secret configured every delivery is refused.
    - **One reply per message, claimed before it is sent** (`replied_at`), so a second run of the job sends nothing; a failed send gives the claim back and the job tries again (4 tries). The number is confirmed either way. No reply is sent for a message older than 24 hours (WhatsApp's free window).
    - **Automatic replies come once a day per number**: to a message with no code, to a number held back for wrong codes. Replies to a code (confirmed, wrong, another number, taken) come every time. Under load two messages of one number in the same instant could both be answered; nothing guards that beyond the check.
    - **Replies go through `WhatsappClient`** (`AWEZ_WHATSAPP_CLIENT`: `log`, the default, or `cloud`), apart from the confirmation driver, so the webhook can be tried end to end without Meta. `log` is not refused in production: the number is still confirmed, only the chat stays silent.
    - **Events are kept 30 days** (the message as received and the sender's WhatsApp id), then deleted by the sweep that runs every ten minutes; the same sweep queues again a message whose job never ran.
    - **Production refuses `whatsapp_inbound` half set up**: the number, the app secret and the verify token must be there at boot.
    - **The Graph API version is in configuration** (`AWEZ_WHATSAPP_GRAPH_URL`, default `https://graph.facebook.com/v23.0`): the owner sets the version their Meta app shows.
