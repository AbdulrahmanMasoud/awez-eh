# Report 010: Restaurants, shops and pharmacies

- PR: #18 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/18). CI: green on 8742c57 (run 47417896847); see the PR for the report commit.
- Branch: task/010-places. Commit: 8742c57 (the last before this report).

## What changed

- **Everyone can browse places.**
    - The list shows published restaurants, shops and pharmacies only, 20 a page.
    - Filters: category (a parent such as "مطاعم" includes its subcategories), district, distance from a point (5 km unless asked, 20 km at most), **open now**, delivers, and "has an offer running now".
    - Sorts: newest (the default), by name, and nearest.
    - Every place says whether it is open and what comes next, as the app will show it: "يقفل 11:00 م", "يفتح 5:00 م", "يفتح بكرة 9:00 ص", "يفتح الأحد 9:30 ص", "مفتوح 24 ساعة". An English reader gets "Opens tomorrow 9:00 AM". A place whose hours nobody entered says neither open nor closed.
    - A place's page shows its logo, cover and photos, the week's hours, its menu or products under their headings in the owner's order, and the offers running now.
    - **A place's phone, WhatsApp number and location are shown as they are.** They are the business's own, printed on its sign, not a person's. Nothing of the owner's account appears anywhere: no name, number, email or id.
    - The app gets the categories as a tree with icons and the districts from one cached endpoint.
- **"Open now" is answered by the database**, so asking for open places gives full pages of open places. It is proven equal to the existing calculator (the test's size is under Verification).
- **Owners add and run their own places from the app.**
    - A resident with a confirmed number adds a place with its logo, cover, photos, phone, WhatsApp number and hours, as a draft or sent to review. Nobody else sees it until a moderator approves it.
    - "My places" lists them in every status, with the rejection reason and what the owner may do next: send to review, pause, resume, close.
    - Changing the phone, the WhatsApp number or "delivers", or removing or reordering photos, keeps a published place public. Changing the name, the category, the description, the district, the address or the pin, or adding a logo, a cover or a photo, hides it until a moderator approves it again (the brief's rule).
    - **Hours, the menu and offers are never reviewed** and never hide a place. The owner replaces the week's hours in one call; two shifts that overlap are refused, Saturday night into Sunday included. Items have an optional price ("ask in the shop" without one), a heading, a photo, and "not available now"; the owner reorders them. Offers have a start, an end and an optional photo.
    - **A place may have 5 offers that have not ended** (running, or still to start). You change the number on a new settings page, إعدادات الأماكن.
- **Owners claim the places your team entered.**
    - On a published place nobody owns, a resident with a confirmed number sends a note and one to three photos of proof (the shop's sign with them, or the commercial register).
    - The proof is private. It never gets a public file, it is stripped of location and camera data, and only moderators open it, through a 5-minute link that is logged each time.
    - A moderator approves (the place is the resident's from that moment, and they can edit hours, items and offers) or refuses with a reason. The resident is told in their language and may claim again.
    - If two residents claim the same place and one is approved, the other is refused at once and told why.
    - **The proof is deleted 30 days after the decision**, by the same daily job that deletes craftsmen's ID images. The decision stays.
- **The admin panel has الأماكن** under المحتوى.
    - **Data entry adds places**, with a form for the details, the place's numbers, the pin and the pictures. A place they add has no owner and **waits for review like any other**: data entry cannot publish.
    - After saving, data entry sets the week's hours in one editor (a list of shifts under each day) and adds items and offers on the same page.
    - The list has a tab per status and filters by category, district, "has an owner" and "open now".
    - A place's page shows its pictures, numbers, hours, pin, owner (their own number masked; "show number", logged), its history, and the buttons its status allows: approve, reject, take down.
    - **The team edits a place only while nobody owns it.** Once a place has an owner, its edit page closes for everyone, super admins included; a moderator who wants a change rejects or takes down with a reason (decision 3).
- **المراجعة has bulk approve.** Tick rows, press "موافقة على المحدد", confirm. Each place is published through the same step as a single click, so the activity log has one entry per place and each owner gets their own notification. It works for properties and craftsmen too. Places appear in المراجعة and in the dashboard's محتاج قرارك; a place with no owner is flagged "بدون مالك".
- **The panel has طلبات الملكية** under المحتوى, with a badge counting the claims waiting, oldest first. A claim's page shows the place, the resident (number masked), the note, and the buttons: open a proof photo, approve, reject with a listed reason or free text.
- **Demo places** have a drawn logo, a cover and two photos, the hours they had (one pharmacy open 24 hours, the others until 03:00, restaurants past midnight, shops with a midday break), menus under headings, running offers, and three waiting claims with a drawn register as proof.
- **Housekeeping:** task 009 is marked done (#17) in the index and in `PROGRESS.md`.

## Decisions for the owner

1. **Items are grouped under headings** (DECISIONS 128).
    - Done meanwhile: a new optional field `section` on each item ("مشروبات"). The brief says "grouped as the owner orders them" and items had no group.
    - Costs:
        - as done: one small column; an owner types the heading on each item, and a typo makes a second group;
        - headings as their own list (rename once, reorder groups): about a day more, and one more screen in the app.
2. **The proof of a claim does not go through the normal upload** (DECISIONS 130), the same choice as the ID images of task 009.
    - Done meanwhile: the brief said "uploads to a private collection". Normal uploads get two public sizes at once, so the proof is sent straight to the claim endpoint as a multipart form.
    - Costs:
        - as done: the app sends the note and up to three photos in one request;
        - through uploads: a commercial register would have a public file for a while, even at an unguessable address.
3. **Admins do not edit a place that has an owner** (DECISIONS 132, OPEN_QUESTIONS 16).
    - Done meanwhile: data entry and super admins edit a place, its hours, items and offers only while it has no owner. It follows the rule you approved for residents' listings (DECISIONS 117).
    - Costs:
        - as done: a typo in an owned place's name needs the owner, or a rejection with a reason;
        - letting admins edit owned places: about half a day; your team could then change what a business says about itself, and each change would need to be logged and probably told to the owner.
4. **Who may do what with places** (DECISIONS 132).
    - Moderators: see places, approve, reject, take down; see and decide claims, open the proof.
    - Data entry: see places, add them, edit the unowned ones. They do not approve and do not see claims.
    - Sales: nothing.
    - Super admins: everything, and إعدادات الأماكن.
    - A super admin can change all of it on the roles screen.
5. **Bulk approve is for every kind**, not places alone (DECISIONS 132).
    - Done meanwhile: the queue is one screen for all kinds, so the button is there for properties and craftsmen too.
    - Costs: as done, a moderator can approve 10 properties in one confirm without opening them; limiting it to places is one line.
6. **A new place is a draft unless the app sends `submit: true`** (DECISIONS 129).
    - Done meanwhile: the same as properties and craftsmen. The brief says "pending review"; the app gets exactly that by sending `submit: true`.
    - Costs: always pending review would be one line, and an owner could not finish the menu before sending.
7. **What counts toward the 5 offers** (DECISIONS 129).
    - Done meanwhile: offers that have not ended, the ones still to start included. Ended offers do not count.
    - Costs: counting only the offers running now would let a place queue any number of future offers.
8. **The sidebar says الأماكن** (the brief's word). The approved design says المطاعم والمحلات. One word in `lang/ar/admin.php` (OPEN_QUESTIONS 15).
9. **No limit on how many places an account owns** (OPEN_QUESTIONS 14). Properties have one (10). The brief names none for places; each place is reviewed before it is public. A setting like the properties' one is about two hours.

## The owner's steps

1. After the deploy runs the migrations, run `php artisan db:seed --class=ReferenceDataSeeder --force` once, so the existing roles get the places' permissions. Seeding takes nothing away.
2. The scheduler and the worker need nothing new: the daily cleanup keeps its time (03:30 UTC) and its queue (`media`). Its job has a new name (Deploy notes).
3. No new env names. The 30 days of a claim's proof are in `config/awez.php`; the limit of offers is on إعدادات الأماكن.
4. Check after the deploy:
    - a data entry admin sees الأماكن with "إضافة مكان", and no طلبات الملكية;
    - a moderator sees الأماكن, طلبات الملكية and places in المراجعة, with "موافقة على المحدد" after ticking rows;
    - `GET /api/v1/places/options` answers with the categories and districts;
    - `php artisan schedule:list` shows `DeleteDecidedDocuments`.

## Verification

**`sail composer check`:** Pint, Rector and Larastan (max, no baseline, no ignores) pass. Pest passes 2,234 tests with 8,860 assertions. `main` had 1,967; this task adds 267:

| File | Tests | What it proves |
| --- | --- | --- |
| `Unit/Domains/Places/OpeningStateTest` | 17 | when an open place closes and a closed one opens (today, tomorrow, days ahead, next week); shifts across midnight; shifts that touch; a week open around the clock; no hours; the edges of an interval; wall-clock times across a clock change |
| `Unit/Domains/Places/OpeningWeekTest` | 18 | weeks whose shifts never meet (10 shapes) and weeks that overlap (7 shapes, Saturday night into Sunday and 24-hour days included); times of day as seconds |
| `Places/OpenNowScopeTest` | 3 | **the SQL scope against the calculator** (below); the same instant read as Cairo's weekday and hour; a place with no hours |
| `Places/PublicPlacesTest` | 30 | published only; the public shape with the place's own numbers and exact pin; the opening label in 7 situations and in English; 404s; cursor pages for each sort; each filter; "open now" at 5 moments agreeing with what each row says; running offers only; the radius and its 20 km cap; the partial indexes; the options and their cache; items and offers of a place; `claimable`; **no public answer carries the owner's or a claimant's number (four forms), id, email or name** |
| `Places/OwnerPlaceTest` | 60 | create as draft or to review; pictures from uploads; status, owner and review never taken from the request; phone required; 13 invalid inputs with Arabic messages; overlapping hours refused; hours replaced without a review; each field that stays public and each that does not; new against removed or reordered photos, removed files deleted; no-op edits; rejected and paused places; a closed place; every owner move; "my places"; guests on all 17 owner routes |
| `Places/PlaceItemsAndOffersTest` | 27 | items: add, edit, photo replaced and removed, reorder, delete, the 300 limit; offers: add in UTC, invalid windows, **the limit of 5 not ended** (and from the settings), an ended offer brought back, the end kept after the start, owner sees all and others the running ones; an item or an offer under another place is 404; a closed place; other statuses; "has offers" in the owner's own answers |
| `Places/PlaceClaimsTest` | 26 | the claim with its proof stored privately, cleaned, with no size and no public file; the proof in no answer; an owned place, a second waiting claim, no phone, an unpublished place; claiming again after a refusal; invalid claims in Arabic; all images or none; approve gives the place, with who, when, log and notification in the claimant's language; reject with a reason; decided once; the other claimants refused and told; a place that got an owner meanwhile; own claims only; **deletion at 30 days exactly, rows and files, keeping the decision**; one job for both kinds, twice; one failing deletion does not stop the other; deletion with the account |
| `Places/PlaceOwnershipTest` | 18 | with real tokens: B never sees A's unpublished place, items or offers (404, five statuses); **none of the 13 owner routes lets B change A's place, hours, items or offers** (403 published, 404 otherwise, six statuses) nor a place nobody owns; B cannot reach A's item through B's own place; A's uploads and photos refused to B; B never sees A's claims; the policies' answers, admin abilities included |
| `Places/PlaceLifecycleTest` | 17 | each Action's move, log and event after commit; the review's columns; reasons required; the owner's notification per review and none for a place without an owner; a place added by the team; the team's edit of an unowned place, logged without a number; no edit of an owned place; whose change of hours is logged; the settings' Action |
| `Admin/PlacesResourceTest` | 42 | الأماكن per role and page; the edit page closed for an owned place; status tabs and the four filters; data entry adds a place (pending, unowned, logged, not in the API); the form's checks; the edit of an unowned place; the week editor and its overlap check; a place's page; moves per status, into the log and the owner's notifications; data entry cannot approve; "show number" per role, logged without it; items and offers through the Actions, the limit included, read-only on a place's own page; the kind in المراجعة with its flag; **bulk approve: 5 places, 5 log entries, 1 notification for the one owned**; a row reviewed meanwhile skipped; bulk for properties, not on the dashboard; طلبات الملكية per role, list, page, proof through a signed link (logged, never another claim's), approve, reject, a place owned meanwhile; إعدادات الأماكن; Western digits |
| `Database/DemoPhotosTest` | +1 | a demo place's logo, cover and photos, and a waiting claim's private proof, drawn once |
| `Database/ConstraintsTest` | +2 | one waiting claim per place and account, enforced by the database; a new claim after a decision |

The new files hold 258 of the 267. The other 9 are the two rows above, a row for `place_claims`' indexes in `SchemaTest`, and the rows the schema and architecture tests add by themselves for a new model (its primary key, its enum's CHECK, its factory, its policy, its relationships).

- **The scope-versus-calculator test:** 120 places, each with a random week (per weekday: closed, one shift, past midnight, a midday break, 24 hours from midnight, 24 hours from any minute, an afternoon and a night shift, or two random times), compared at **1,148 moments**: 400 random seconds over four weeks; the exact opening and closing minutes of 60 real rows with the second before and after, on their day and the day after (720); and 14 moments around each of 2026's two clock changes (28). That is 137,760 comparisons with no disagreement. The test also checks that between 10% and 90% of answers are "open", so it cannot pass by everything being closed. It takes about 16 seconds.
- **Existing tests of tasks 008 and 009: all pass. The ones touched, and why:**
    - `Services/ProviderVerificationTest` (009), 5 lines: the daily job was generalized as the brief asks, so its class is now `Moderation\Jobs\DeleteDecidedDocuments`. The three tests that name the job (twice idempotent, the schedule) name the new class; their assertions are unchanged.
    - `Admin/ProvidersResourceTest` (009) and `Admin/ReviewQueueTest` (008), 1 line each: the list of review kinds now ends with `places`.
    - `Admin/AdminPermissionsTest`: the moderator's seeded permissions now include the places' and the claims'; a new assertion for data entry.
    - `Admin/PanelAccessTest`: the sidebar per role now includes الأماكن, طلبات الملكية and إعدادات الأماكن.
    - `Database/SchemaTest`: the delete rules of `place_claims`' three foreign keys and the new indexes.
    - `Moderation/ReportsTest`: the morph map has `place_offer` and `place_claim`.
    - `Arch/MediaTest`: 13 models with media, was 11 (offers and claims).
    - `Ownership/AccountOwnershipTest`: the ids account routes take now include `place`, `placeItem` and `placeOffer`, each guarded by `PlacePolicy`.
    - No test of real estate's or craftsmen's behaviour changed.
- **Mutation testing:** not extended. It was tried on the new pure rule (`OpeningWeek`): 80% (66 of 82), the survivors being changes to named constants and to integer casts that PHP's strict types make equivalent. Reaching 100 would mean rewriting it around the tool, so it carries no `mutates()`; its 18 unit tests and the 137,760 comparisons cover it. `sail composer test:mutate` is unchanged by this task (no class under it was touched).
- **Coverage** of `app/Domains`: 97.8% (2,488 of 2,544 lines); Places 98.1%, Services 99.2%, Moderation 97.1%. Measured before the last small fix.
- **Tests first:** the two pure rules (the next change, the week's overlap) and the scope-versus-calculator test were written with their code in the same step, the scope's test before the scope. The API and panel tests were written right after each piece's code, not strictly before it.
- **Size:** 131 new files under `app` (6,528 lines), of which the status Actions, the events, the listener, the review notification, the policy's API answers, the review kind and the page's moderation buttons are configuration of task 009's shared pieces: no moderation logic was copied. 2,816 lines of tests.
- **Migrations on `testing`:**
    - `migrate:fresh --seed` succeeded: 40 demo places (33 published), all 40 with pictures (160 images), 72 items under headings, 45 offers running, 3 waiting claims with 3 proof images; 1 pharmacy open 24 hours, 23 places closing after midnight, 54 place-days with a midday break;
    - `migrate:rollback --step=2` removed this task's two migrations (`place_claims`, the `section` column, the two partial indexes, the offers' index, the settings row: all gone);
    - `migrate` applied them again (all back, the offers' limit at 5).
- **API docs:** `sail composer docs` generated without errors; the 22 new endpoints are under "Places".

**Real run** on the worktree's own stack (http://localhost:8034, its own database, fake sign-in on, a queue worker on `default,media`), on Friday 4 December 2026 around 22:00 Cairo time:

- **Data entry added three places** through `AddPlace` and `SetOpeningHours`, in the panel's context: a pharmacy open 24 hours, a grill open 12:00 to 02:00, a boutique open 10:00 to 15:00 and 17:00 to 23:00.
  ```
  each: status pending_review, owner none | in GET /places: none of the three
  log: place_added (data entry), place_hours_set (data entry), for each
  ```
- **Bulk approve, in a browser**, signed in as a moderator with the authenticator code: المراجعة, the tab الأماكن (7 waiting, the three flagged "بدون مالك"), three rows ticked, "موافقة على المحدد", confirm (`010-bulk-approve.jpg`).
  ```
  the queue: 7 -> 4 | the three: published, reviewed by the moderator
  log: approve (moderator) once per place, three entries
  ```
- **`open_now` at four moments** (`ListPlaces` with each moment, since HTTP always asks "now"), then over HTTP at the real time:
  ```
  Friday 10:30 (morning):          pharmacy, boutique
  Friday 16:00 (the shop's break): pharmacy, grill
  Saturday 01:30 (past midnight):  pharmacy, grill
  Saturday 04:00:                  pharmacy
  GET /places?open_now=true at 22:01: all three: "يقفل 11:00 م" (boutique), "يقفل 2:00 ص" (grill), "مفتوح 24 ساعة" (pharmacy); claimable: true
  ```
- **A resident claimed the boutique.**
  ```
  POST /places/{id}/claim before a confirmed phone -> 403 phone_required
  after confirming the number (code from storage/logs/phone-verification.log):
  POST /places/{id}/claim (note, 2 photos) -> 201 {"status": "pending", "decided_at": null}
  again -> 409 claim_exists | PUT hours before approval -> 403
  stored: 2 images on the private disk; on the public disk: false; sizes made: none
  the moderator's signed link -> 200 image/jpeg | with its signature changed -> 403 | without one -> 403 | for a data entry admin: refused
  ```
- **The moderator approved it in the browser**: طلبات الملكية (badge 1), the claim's page (`010-claim-page.jpg`, the claimant's number masked), قبول, confirm: "المكان بقى باسم صاحب الطلب".
  ```
  GET /me/place-claims -> approved, decided 2026-12-04T20:04:03Z
  GET /me/places -> the boutique, published, allowed_actions ["pause", "archive"], claimable false
  notification: {"type": "place_claim_approved", "title": "المكان بقى باسمك", "body": "طلب ملكية «بوتيك النخبة (تجربة)» اتقبل. تقدر تعدّل المواعيد وتضيف أصناف وعروض.", ...}
  ```
- **The new owner edited hours, added an offer and an item; the place answered "يقفل" and "يفتح".**
  ```
  PUT hours (Friday 10:00-15:00 and 17:00-23:30, Saturday 09:00-14:00) -> published, {"is_open": true, "open_until": "2026-12-04T21:30:00Z", "label": "يقفل 11:30 م"}
  PUT overlapping hours -> 422 opening_hours_overlap
  POST offer -> 201 | POST item (section "رجالي", price 1250.50) -> 201 {"amount": "1250.50", "currency": "EGP"}
  guest GET /places/{id}: "يقفل 11:30 م", has_offers true, the offer, items [("رجالي", [("جاكيت شتوي", "1250.50")])], phone +20482609012, location exact
  PUT hours without the evening shift -> published, {"is_open": false, "opens_at_next": "2026-12-05T07:00:00Z", "label": "يفتح بكرة 9:00 ص"}; no longer in GET /places?open_now=true
  PATCH delivers and WhatsApp -> published | another resident: PUT hours -> 403, POST offer -> 403
  PATCH name -> pending_review; guest GET -> 404
  ```
- **The place's page in the panel** after all that (`010-place-page.jpg`): the place's numbers, the week's hours, "مقفول دلوقتي", the owner with a masked number, and the history: claim, claim approved, edit sent back to review.
- Not driven in a browser: the create and edit forms, the week editor, the items' and offers' tables. The tests request and submit them.

**EXPLAIN** on the worktree's dev database with the demo's published places copied to 19,833 (spread over about 50 km, with 166,531 opening-hour rows and 9,055 offers), analyzed, then the copies deleted:

| Query | Plan | Execution |
| --- | --- | --- |
| newest (default) | Index Scan Backward on `places_published_newest_index`, 21 rows read | 0.45 ms |
| name | Index Scan on `places_published_name_index`, 21 rows | 0.15 ms |
| nearest within 5 km | the GiST index (1,081 candidates), distance for the 645 inside, top-N sort | 24 ms |
| nearest within 20 km | the GiST index (16,934 candidates), distance for 10,435, top-N sort | 618 ms |
| newest, open now | merge semi join of the newest index with `opening_hours_place_id_weekday_index`; stops after 621 places for 21 open ones | 13 ms |
| nearest within 5 km, open now | the 645 places inside, each looked up in the hours' index | 48 ms |
| newest, has an offer | merge semi join with `place_offers_place_id_ends_at_index`, 61 places read | 0.7 ms |
| name, restaurants, delivers | the name index, 21 rows | 6 ms |
| name, restaurants, open now | the name index passes 4,829 places to find 21 open restaurants | 16 ms |

## What the review found

The author reviewed the diff against the brief and CLAUDE.md's invariants (ownership, private numbers, money, UTC, PostGIS, Arabic normalization, idempotent jobs, secrets, moderation, API stability). It is a self-review, not an independent one:

- **Ownership:** every owner route asks `PlacePolicy::update` for the place in the URL, and an item or an offer is looked up inside that place only. Tests use real tokens. Nothing found.
- **Private data:** no answer carries the owner's account. The claim's proof is in a private collection with no sizes and no URL; the admin log of a team edit names the fields, never a number.
- **Found and fixed: "has offers" in the owner's own answers.** After an edit or a status move the place was answered with all its offers loaded, so one ended offer made `has_offers` true. The resource now loads what the list loads (offers running now). A test covers it.
- **Found and fixed: lazy loads in the panel.** The items' and offers' tables asked each row's place for its owner one query at a time; they are loaded with the rows now.
- **Found and fixed: an owned place's items and offers in the panel.** They were read-only because the edit page is closed for an owned place. The tables now refuse by themselves too, whatever page asks. A test covers it.
- **Money, time, PostGIS:** prices are decimal strings from `Money`; offers are stored in UTC and typed in Cairo time in the panel; "near" and distances are PostGIS's. Opening hours are the one exception to UTC, as invariant 4 says.
- **Jobs:** the generalized job takes no payload, is unique, and finds nothing on a second run.
- **API stability:** additions only. No existing endpoint changed.
- **Existing data:** the migration only adds (a table, a nullable column, indexes). The main checkout's places are untouched.
- Not checked: the panel's create and edit forms in a real browser (the tests submit them).

**A second review, by a reviewer who did not write the PR, before merging:**

- **Ownership:** items and offers are bound inside their place (another place's item answers 404), and every owner route asks `PlacePolicy::update`. Nothing found.
- **Claims:** a decision locks the place and the claim; approving refuses the other waiting claims, and a place that already has an owner cannot be given again. Nothing found.
- **Fixed:** deleting an item or an offer of an archived place was allowed while adding and changing were refused. It now answers `not_editable` too, with a test written first.
- **Reverted:** the PR had extended the wording of invariant 4 in `CLAUDE.md` to name `Place::openNow()`. The run's rules reserve changes to invariants for the owner, so the line is back as it was; DECISIONS 127 records the scope. The owner may add the pointer.
- **For the owner to know:** the "Moderated content" paragraph of `CLAUDE.md` gained one sentence on private decision images (kept 30 days after the decision). It describes this task's pattern and changes no earlier rule.
- A place's own phone and WhatsApp are public by design (a business's number); the owner's account number, id and email are not in any public answer (tested).

## Not done and follow-ups

- **`nearest` at scale** (OPEN_QUESTIONS 13): a distance is computed for every published place inside the radius, about 60 microseconds each: 24 ms for 645 places within 5 km, 618 ms for 10,435 within 20 km. Fine for Sadat City. PostGIS's index ordering is the change if needed, as for properties.
- **"Open now" with a rare combination** reads past the places that do not match (4,829 for 21 open restaurants by name, 16 ms). Fine at this size.
- **Reordering items in the panel** is not built: the API reorders; in the panel a new item goes last (DECISIONS 132).
- **No limit on places per account** (decision 9).
- **The sidebar's count on المراجعة** does not refresh after a bulk approve until the next page load. It was so for single approvals too.
- **Reports on items and offers** (abuse) come with step 2.9, as the brief says.
- **Mutation testing** was not extended (see Verification).
- **The demo's three claims and the items' headings** appear after a fresh seed. An existing database (the main checkout's) gets the places' pictures by running `DemoPhotosSeeder` again, but not the headings or the claims.
- Out of scope, as the brief says: text search (2.6), chat (2.8), reviews of places, the duty pharmacy's API (3.5).

## Deploy notes

- **Migration** `2026_12_04_200000_create_place_claims_and_place_public_indexes`: the table `place_claims` (one waiting claim per place and account, by a partial unique index), a nullable column `place_items.section`, two partial indexes on published places, one index on `place_offers`. Quick at today's size.
- **Settings migration** `2026_12_04_200100_create_place_settings`: `places.active_offers_per_place` = 5.
- **The daily job was renamed:** `App\Domains\Services\Jobs\DeleteDecidedVerificationDocuments` is now `App\Domains\Moderation\Jobs\DeleteDecidedDocuments` (same schedule, same queue). A copy of the old job still waiting in the queue at the moment of the deploy would fail once; the next day's run does its work.
- **New service provider:** `PlacesServiceProvider` (route bindings, listeners, the options' cache, the deletion Action's tag).
- **No new packages. No new env names.** New config: `awez.places.claims.proof_kept_days`.
- **Roles:** re-seed reference data once to add the new permissions to the existing roles (the owner's steps).
- **API:** additions only (22 endpoints under `/api/v1/places`, `/api/v1/me/places` and `/api/v1/me/place-claims`).
