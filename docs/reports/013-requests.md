# Report 013: Requests ("what do you want")

- PR: #22 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/22). CI: see the PR; this report's commit follows b069884.
- Branch: task/013-requests. Commit: b069884 (the last before the report was completed).

**Read first: one rule is tighter than DECISIONS 46 said** (decision 1 below). Entry 46 let everyone read an open request. The brief of this step says a craftsman who was not matched must not read a services request. So a request for a craftsman, a place or a property is now read only by its owner and by the accounts it was sent to. Nothing was stopped: no new package was needed.

## What changed

**For a resident**

- **Writing a request**: `POST /api/v1/requests` with what kind it is (a craftsman, a restaurant or shop, real estate, something used, something else), the trade or the category, the text, an optional budget, a district or a pin, and up to 3 photos. It shows at once; nobody reviews it first. It needs a confirmed phone number.
- **No phone numbers and no links in the text.** "كلمني على 01012345678" is refused with "متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات." The same for "٠١٠ ١٢٣٤ ٥٦٧٨" and for a link or an email. A budget ("4500 جنيه") passes.
- **Limits**: 3 open requests at a time and 5 new ones in 24 hours. The answer says which limit, in Arabic.
- **A request stays open 7 days**, then it expires by itself. Its owner may close it earlier (`POST /requests/{id}/close`).
- **My requests**: `GET /me/requests`, and `GET /requests/{id}` with every reply.
- **Replies are private.** The owner reads all of them. Each replier reads only their own. A reply shows who wrote it, their craftsman profile or their places when they have one, and an optional price. It never shows a phone number.

**For a craftsman, a place owner, a property owner**

- **They are told of the requests that suit them**, each one once, by a notification (push comes in step 3.4):
    - a craftsman: requests of their trade, when their own service radius reaches the request;
    - a place owner: requests of their place's category, in the same district or within 5 km;
    - a property owner: real-estate requests in the same district or within 5 km, for rent or for sale as the request says. Not for a property the platform brokers.
- **`GET /requests/for-me`**: the open requests sent to me, newest first, each marked `new` the first time.
- **Replying**: `POST /requests/{id}/replies`, once per request; `PATCH` changes the reply while the request is open. The same text filter.
- **A request for something used, or "something else", is told to nobody.** Every signed-in resident finds it in `GET /requests/open`, which takes `q` to search.

**For the owner and the team**

- **الطلبات** in the panel under النشاط: every request, who it was sent to and why, who answered. A moderator closes an abusive one with a reason; the resident reads the reason.
- **The sales team** sees the real-estate requests only, filters them by district, and answers one as the platform. These are the commission opportunities.
- **طلبات من غير رد** on the dashboard: open requests older than an hour that nobody answered, with a button that looks again at twice the distance.
- **إعدادات الطلبات**: days open, the two limits, the distance. Super admins.

**For the code**

- One new table, `request_matches`. One new column, `requests.closed_at`. A unique key on `request_replies` (one reply per account).
- `MatchRequest` (who is told), `ContactFilter` (the text filter), `RequestsSettings`, two jobs (`MatchRequestToAdvertisers`, `ExpireRequests`), eight endpoints.

## Decisions for the owner

Each is recorded in `DECISIONS.md` (step 2.7) and marked **Review** there.

1. **Requests of services, places and real estate are read only by the accounts they were sent to** (DECISIONS 146).
    - Done: owner always; matched accounts while it is open; everyone else gets 404. After it closes or expires, the owner only.
    - The cost: a craftsman who replied cannot open the request again once it closes. There is no "requests I replied to" list.
    - The other way: keep entry 46 (everyone reads open requests). Then any craftsman reads every request, and the brief's rule cannot hold.
2. **Requests stay out of `GET /search`; the public feed takes `q` instead** (DECISIONS 151).
    - `/search` is open to guests and shows moderated content. Requests are residents' text that nobody reviewed, and most are private.
    - `GET /requests/open?q=` searches the open requests of the two public areas, signed in, with the same engine. A word that only a services request holds finds nothing there (a test, and the real run below).
    - The other way: a `requests` group in `/search` for signed-in callers. It costs a second shape of `/search` and the privacy tests again.
3. **A district without a centre: the craftsmen based in that district are told** (DECISIONS 147). No district has a centre yet (OPEN_QUESTIONS 3). Without this, a request with a district and no pin would reach no craftsman today. The cost: a craftsman next door whose radius would reach it is not told, until centres are entered.
4. **Rent or sale is read from the request's text** (DECISIONS 147). "عايز شقة إيجار" goes to owners of properties for rent. A request that says neither goes to both. The kind of property is not read: the owner of an office for rent is told of a request for an apartment for rent (seen in the real run). The other way: a field on the request for the purpose and the type.
5. **What the text filter counts as a phone number or a link** (DECISIONS 149). Ten digits from a zero, a mobile without its zero, any eleven digits, a plus and ten; in any digit script, joined across spaces and dashes. Links: `http`, `www.`, common endings, emails. It misses numbers spelled in words or split by letters. It refuses a long order number. Reports handle the rest.
6. **A match is marked as told before the notification is written** (DECISIONS 148). So nobody is told twice, whatever runs twice. The cost: a crash between the two leaves one account untold; it still finds the request in its feed.
7. **Replies: a second `POST` is refused (409), a `PATCH` edits** (DECISIONS 150). The brief says "editable"; it names no endpoint.
8. **Views of a public request are counted once per account through the cache**, not a table (DECISIONS 150). `replies_count` is shown to the owner only.
9. **The sales team's "district" is a filter**, not a district per sales account (DECISIONS 152). An admin has no district. The other way needs a column and a screen.
10. **The platform's answer is not filtered**, and a second answer replaces the first (DECISIONS 152). Sales may leave the office's number. The admin who wrote it is in the log.
11. **"Twice the default radius" means twice each craftsman's own radius, and twice the 5 km for places and properties** (DECISIONS 152). Craftsmen have no default radius.
12. **The reasons for closing a request**: abuse, repeated or an advert, not a request, contact details, other (DECISIONS 152). Wording in `lang/ar/requests.php`.

## The owner's steps

On production, when this is deployed:

1. `php artisan migrate --force`. It creates `request_matches`, adds `requests.closed_at`, the unique key on replies and two indexes, and the settings' defaults.
2. `php artisan db:seed --class=ReferenceDataSeeder --force`, so moderators and sales receive their new permissions.
3. A queue worker must be running on `default`: matching is a queued job. The scheduler must be running: `ExpireRequests` runs hourly.
4. Enter each district's centre when the list is ready (OPEN_QUESTIONS 3): requests with a district and no pin then reach craftsmen by their radius.

## Verification

### Tests

- `sail composer check`: green. Pint, Rector and Larastan (max, no baseline, no ignores) pass. Pest passes 2,755 tests with 14,453 assertions. `main` had 2,624; this task adds 131.
- Tests added: 131 (in `tests/Feature/Requests`, `tests/Unit/Domains/Requests`, `tests/Feature/Admin/RequestsResourceTest.php`, and cases added to the ownership, schema, seeders and admin tests; datasets count per case).
    - **Ownership** (`RequestOwnershipTest`, 10): a services request answers 404 to an account it was not matched to, to a craftsman of the same trade who was not matched, and for each matched area; a matched account reads and replies but cannot close; each replier reads only their own reply and the owner all; a reply is not found through another request's address; only the owner closes; a closed or expired request is the owner's alone; `GET /me/requests` lists only mine; **no phone number, email or account id in any request or reply answer** (every endpoint's body is searched, with numbers on every account involved).
    - **Writing** (`CreateRequestTest`, 14): open at once, 7 days, queued for matching by id after commit; a pin without a district; no job for the public areas; photos; a confirmed phone; validation; **the text filter over HTTP, in Arabic and English**; budgets pass; the two limits with the defaults over HTTP and with tuned settings through the Action.
    - **The filter** (`ContactFilterTest`, 4 tests over 60 texts): ASCII, Eastern Arabic and Persian digits, spaced, dashed, with a country code, inside words; links, bare domains, emails; and what must pass (prices, years, sizes, short numbers).
    - **Matching** (`MatchRequestTest`, 15): each area's rule with a near, a far, an unpublished, a brokered and a wrong-trade row; the district's centre; the fallback without a centre; the radius from settings; nobody for the public areas; **each match told once however often the job runs**; a stored but untold match is told, a told one never again; the database refuses a second row; the wider run adds only who is new; a closed request tells nobody; the job takes ids and is unique; **one insert-select, no candidate rows read into PHP**.
    - **Replies** (`RepliesTest`, 9), **the feeds** (`RequestFeedsTest`, 8: for-me marks seen and counts a view once; the public feed and its `q`, which never finds a matched-area request; expiry and its schedule), `PurposeInBodyTest`.
    - **The panel** (`RequestsResourceTest`, 15): 200, 403 or 404 per role for the list and for a request of each kind; the filters and tabs; a request's page with its matches and replies and **no full phone number**; closing with a reason (admin log with who and why, the owner told); the sales team's view and the platform's answer; the dashboard list and the wider matching; the settings page, its validation, its log and its permission.
- **Existing tests touched, and why:**
    - `tests/Feature/Ownership/PoliciesTest.php`: "an open request" was among the rows anyone may see. That is no longer true for a matched area. It is now two cases (a public area: every signed-in resident; a matched area: its matched accounts only), and requests of matched areas joined the owner-only cases.
    - `tests/Feature/Ownership/AccountOwnershipTest.php`: the list of route parameters guarded by a policy gained `reply` and `serviceRequest`.
    - `tests/Feature/Database/SchemaTest.php`: the new table's foreign keys and indexes. **And a fault found on the way:** two of its tests built every model while tests were collected, before the app boots; run alone the file failed with "A facade root has not been set" (on `main` too). The two tests now walk the models inside the test.
    - `tests/Feature/Database/SeedersTest.php`: demo requests are matched for real now, so "every request has a reply" became "one in five has none, every reply to a matched request comes from a matched account, every match was told once".
    - `tests/Feature/Admin/AdminPermissionsTest.php`: the moderators' and the sales team's new permissions.
    - `tests/Feature/Admin/PanelAccessTest.php`: each role's navigation gained الطلبات. "Hides the groups that have nothing" used a moderator and النشاط; every seeded role now has something there, so the test takes the requests away from the moderator's role first.
    - `tests/Feature/Admin/ActivityLogTest.php`: one test added for the fault below.
    - `tests/Feature/Identity/DeleteAccountTest.php`: a deleted account's matches go, and its kept requests carry `closed_at`.
    - `database/factories/ServiceRequestFactory.php`: `closed()` sets `closed_at`.

### Migrations

On `testing`:

- `migrate:fresh --seed`: `request_matches` exists, the four settings are there, the three new indexes exist, `requests.closed_at` exists, the search areas accept `requests`; the demo seeder left 25 matches.
- `migrate:rollback --step=2`: the table, the settings, the indexes and the column are gone, and the search areas are as before.
- `migrate`: all back.
- `sail composer docs` (Scribe) reports no error; the eight endpoints are in the docs under "Requests".

### Plans, on 50,000 open requests and 200,000 matches

Copied into the worktree's database, analysed, explained, then deleted.

| Query | Reads through | Time |
| --- | --- | --- |
| `GET /requests/for-me` | `request_matches (request_id, user_id)`, then `requests_open_newest_index` | 5.7 ms |
| `GET /requests/open` | `requests_open_newest_index`, backward | 3.4 ms |
| Is this account matched to this request (the policy) | `request_matches (request_id, user_id)`, index only | 2.8 ms |
| The hourly expiry | `requests_status_expires_at_index` | 5.4 ms |
| طلبات من غير رد | a sequential read of `requests` | 41 ms |

- The dashboard list reads the whole table at this size (OPEN_QUESTIONS 28). Open requests are few in practice: each expires in 7 days.
- The matching of craftsmen was not measured at scale. It first narrows to the craftsmen of one trade, then measures each one's distance against their own radius. A spatial index cannot serve a radius that differs per row; this is the same limit as OPEN_QUESTIONS 10.

### Real run

On the worktree's stack (`http://localhost:8037`), the demo city, a queue worker on `default,media`.

**The plumbers of the demo city, and a pin at 30.3950, 30.5400:**

| Craftsman | Profile | Own radius | Distance to the pin | Told? |
| --- | --- | --- | --- | --- |
| جمال نصار | published | 9 km | 3.1 km | yes |
| مصطفى الشافعي | published | 9 km | 3.9 km | yes |
| أحمد فرج | published | 3 km | 3.6 km | **no: outside his radius** |
| محمود زكي | waiting for review | 11 km | 1.7 km | no: not published |
| شريف المصري | rejected | 8 km | 0.6 km | no: not published |

```
POST /me/phone -> 201, POST /me/phone/confirm -> 200
POST /requests body='محتاج سباك ضروري كلمني 01012345678' -> 422 body: متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات.
POST /requests body='محتاج سباك ضروري كلمني ٠١٠ ١٢٣٤ ٥٦٧٨' -> 422 (the same message)
POST /requests body='محتاج سباك، التفاصيل على wa.me/201012345678' -> 422 (the same message)
POST /requests (plumber, budget 300, the pin) -> 201 status open, expires_at 7 days later, allowed_actions ['close']
  the job ran: request_matches = جمال نصار (provider), مصطفى الشافعي (provider); one notification each: request_matched «طلب جديد يناسبك»
Gamal GET /requests/for-me -> 200, the request, new: true; again -> new: false
Ahmed (3 km radius, 3.6 km away) GET /requests/for-me -> 200, 0 rows
Ahmed GET /requests/{id} -> 404; Ahmed POST reply -> 404
Mahmoud (profile waiting for review) GET /requests/{id} -> 404
Gamal POST reply 'كلمني على 01098765432' -> 422 (the filter)
Gamal POST reply (price 250) -> 201, with his craftsman profile's id and name
Gamal POST reply again -> 409 already_replied
Mostafa POST reply (price 200) -> 201
Owner GET /requests/{id} -> 200, replies_count 2, both replies with their writers' profiles; no phone-like number anywhere in the body
  a reply's keys: body, created_at, id, mine, offered_price, replier, request_id, updated_at
  a replier's keys: avatar_url, has_confirmed_phone, member_since, name, place, provider
Gamal GET /requests/{id} -> 200, my_reply is his own; no `replies`, no `replies_count`, none of Mostafa's text
Gamal PATCH Mostafa's reply -> 404; Gamal POST close -> 403
Owner GET /me/requests -> the request, open, 2 replies
```

**Matching again, then wider** (the dashboard's button, run through its Action as the demo admin):

```
MatchRequest again at the same radius -> told now: 0
RematchRequest (twice the radius) -> the job ran: أحمد فرج is added (3.6 km is inside 6 km) and told once;
  جمال نصار and مصطفى الشافعي still have one notification each. The admin log has `request_rematched`.
```

**Expiry, with the clock moved 7 days and one hour** (`ExpireRequests` run in the worktree with the time set):

```
before: open -> after the first run: expired -> after the second run: expired, the row untouched
Owner GET /requests/{id} -> 200 expired, 2 replies, allowed_actions []
Gamal (who replied) GET /requests/{id} -> 404; GET /requests/for-me -> 0 rows
Ahmed POST reply -> 404; Owner POST close -> 409 request_not_open
```

**The feeds and search:**

```
4th open request by the same account -> 422 too_many_open_requests «عندك أقصى عدد طلبات مفتوحة. اقفل طلب قديم الأول.» limit 3
Gamal GET /requests/open -> 200: marketplace and other only
Gamal GET /requests/open?q=غساله -> 200: 'عايز أشتري غسالة مستعملة حالتها كويسة.', meta.search term 'غساله'
GET /requests/open?q=سباك (an open services request holds that word) -> 200, 0 rows
GET /search?q=غسالة -> groups: districts, place_categories, places, properties, providers, trades, used_items (no requests)
Gamal GET the real-estate request -> 404; a guest GET /requests/open -> 401
```

- The panel per role is checked by test (200, 403 or 404 for each role on the list, a request of each kind, the settings page and the dashboard list), not in a browser.

### Who was matched, one request in each area

From the real run, on the demo city.

| Area | The request | Who was told | Why |
| --- | --- | --- | --- |
| Services | "محتاج سباك ضروري النهاردة…", trade سباك, a pin | جمال نصار, مصطفى الشافعي | Published plumbers whose own radius (9 km each) reaches the pin (3.1 and 3.9 km). أحمد فرج is 3.6 km away with a 3 km radius: not told. Two plumbers nearer are not published: not told. |
| Places | "عايز مطعم يوصل أكل لعشرة أفراد…", category مطاعم, a pin at the centre | مصطفى شعبان, شريف منصور, حسن حسن, هاني عبد الحميد, فاطمة إبراهيم, هبة المصري | Each owns a published place of a subcategory of مطاعم (popular food, pizza, cafés, grills) within 5 km (0.9 to 3.4 km). شريف منصور owns two that match and was told once. Seven places nearer or as near have no owner: nobody to tell. One owner's place is waiting for review: not told. |
| Real estate | "عايز شقة إيجار غرفتين…", المنطقة السكنية الحادية عشرة, no pin | سامح فرج, إبراهيم عبد الله | Owners of published properties **for rent** in that district that the platform does not broker (an apartment; an office). Not told: the owner of the duplex for rent there, which is brokered; the owner of the factory for sale; two owners whose listings wait for review. The sales team sees the request in the panel. |
| Marketplace | "عايز أشتري غسالة مستعملة…" | nobody | A public area: every signed-in resident finds it in `GET /requests/open`. |
| Other | "حد يعرف مواعيد أتوبيس السادات للقاهرة؟" | nobody | The same. |

## What the review found

The author reviewed the diff against the brief and `CLAUDE.md`'s invariants. It is a self-review, not an independent one.

- **Found and fixed: the Activity log page failed for most entries outside production.** It asked every entry's subject for `name_ar`. A property, a craftsman, a used item and now a request have no such column, and the app is strict about missing attributes outside production, so the page answered 500 as soon as one such entry was on it. On `main` too; no test had an entry of that kind on the page. It now reads the name, the Arabic name or the title from the row, and a test covers a used item and a request.
- **Found and fixed: `SchemaTest` could not run alone** (above).
- **Found and fixed: a comment in the matching said a null district "is never true".** The query builder turns a null into `is null`. No row could match by it today, since places and properties must have a district, but the code now says what it means: a request without a district is matched by distance alone.
- **Found and fixed: the panel's page used a class from `App\Http`** for the reply's length, which the architecture test refuses. The lengths live in `ReplyDraft` now.
- **Found and fixed while testing: a test helper named `craftsman()` already existed in another test file**; Rector then rewrote calls to mine. Renamed.
- **Ownership (invariant 1):** every endpoint goes through `ServiceRequestPolicy` or `RequestReplyPolicy`; a reply is bound inside its request. `request_matches` has an owner (`user_id`) and a policy; no endpoint returns a match row to anyone but its account (as `matched_at` and `new`). Found nothing after the tests above.
- **The commission (invariant 2):** owners of brokered properties are never matched; a test and the real run show it. No request or reply answer carries a number. The text filter refuses numbers in requests and replies. The platform's answer goes out under the platform's name.
- **Money (3):** budget and offered price are `Money` through `MoneyCast`, bigint piasters; the schema test checks both. **Time (4):** UTC everywhere; the panel shows Cairo time through the existing column settings. **PostGIS (5):** matching and the city of a pin are measured in the database; a test counts the queries and reads no candidate into PHP.
- **Search (6):** the feed's `q` goes through `SearchForList` and Scout; the request's `search_text` was already written by the model.
- **Jobs (7):** both take ids or nothing, are unique, have tries, a timeout, a backoff and `failed()`. Running the matching twice told nobody twice, in a test and in the real run.
- **Audit (8):** closing by an admin, the wider matching, the platform's answer and the settings are in the admin log. The answer's text is not logged.
- **Moderation (9):** requests are not reviewed, by the owner's decision; the filter, the limits and the admin's close stand in. The feeds show open requests only.
- **API stability (10):** additions only. No existing endpoint changed shape.
- **Existing data:** the migration deletes a second reply by the same account to one request before adding the unique key (none in production). `down()` restores everything.
- **Domain rules:** `MatchRequest` reads `providers`, `places` and `properties` in SQL, from the Requests domain. It writes only `request_matches`. This is a query across domains' tables, as the public lists of search already do; it calls no other domain's Action because the work is one insert-select.
- **`CLAUDE.md`, every change** (none in "Non-negotiable invariants"):
    - "Laravel practices we follow": one paragraph added, **Requests**: text in a request or a reply passes `NoContactDetails`; who is told is decided only by `MatchRequest` and stored in `request_matches`; a request of a matched area is read only by its owner and its matched accounts and never appears in `GET /search`.
- **Not checked:** the panel in a real browser. The matching of craftsmen at a large scale. Push notifications (step 3.4); the notifications are database rows only, and there is no endpoint to list them yet.

### Second review (the run's reviewer, before merging)

An independent read of the diff: the routes, the two policies, the two resources and `PublicProfileFields`, `ContactFilter`, `CreateRequest`, `ReplyToRequest`, `ShowRequest`, `MatchRequest` and its job, the public feed and its search, and the migration.

- **No defect found in the code.** Who reads a request is decided in one place (`ServiceRequestPolicy::reads`), every route of a request goes through it, and a non-matched account gets 404. The resources carry a name, a picture and a published profile or place: no id, email or number. Limits are counted under a lock on the account, a reply under a lock on the request. The matching is one insert-select with PostGIS and tells each row once.
- **Found, recorded, not fixed here: requests widen the gap in suggested search terms** that the review of task 012 left open. A request's body is not reviewed and its words become words search knows, so a resident can make any word known and then have a searched term with it offered to everyone. Requests never appear in `/search` (tested), so no request is shown; only the term. OPEN_QUESTIONS 29 has the ways to close it; it needs the owner's choice.
- **Checked before merging: the migration deletes duplicate replies** (the newest of one account to one request stays). The main checkout's dev database was read first: 48 replies, no duplicate pair, no wrong `replies_count`, so the migration deletes nothing there.
- For the owner to know: `MatchRequest` reads `providers`, `places`, `properties` and `users` in SQL from the Requests domain (it writes only `request_matches`); the rule allows reading across domains "through Eloquent relationships", and this is SQL for invariant 5's sake. Decision 146 narrows DECISIONS 46, as the brief asks.
- Not done in this review: the panel in a browser; a second real run (the author's is in this report).

## Not done and follow-ups

- **No list of "requests I replied to"**, and a replier loses a closed request (decision 1).
- **No options endpoint for requests**: the app uses the trades and categories it already loads.
- **District centres** (OPEN_QUESTIONS 3) change who is told for requests without a pin (decision 3).
- **The kind of property** is not read from a real-estate request (decision 4, OPEN_QUESTIONS 25).
- **Chat** (step 2.8) is the contact path the filter's message promises; until then contact is through the profile.
- **The mutation suite** was not run. `ContactFilter` and `PurposeInBody` are pure and have unit tests, but are not in the mutation list.
- **OPEN_QUESTIONS**: 22 is updated; 23 to 28 are new.

## Deploy notes

- **New package:** none.
- **Migrations (2):** `create_request_matches_table` (the table; `requests.closed_at`; a unique key on `request_replies (request_id, user_id)` after removing duplicates; partial index `requests_open_newest_index`; `requests_user_newest_index`; the search areas' check gains `requests`); `create_requests_settings` (group `requests`: 7 days, 3 open, 5 a day, 5 km).
- **Queue:** `MatchRequestToAdvertisers` on `default`, after commit, 3 tries.
- **Scheduler:** `ExpireRequests` hourly.
- **Permissions:** `ViewAny`, `View`, `Close`, `Rematch`, `AnswerAsPlatform`, `ViewRealEstate` on `ServiceRequest`, and `View:RequestSettings`. Moderators: the first four. Sales: the last two of the six. Given by `ReferenceDataSeeder`.
- **Cache:** one key per account and public request viewed, until a day after the request expires.
- **The platform account** must exist for the sales team's answer (it does once a brokered property was created; `EnsurePlatformAccount`).
