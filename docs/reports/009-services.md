# Report 009: Craftsmen and services

- PR: #17 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/17). CI: green on 5e031c2 (run 47402353279); see the PR for the report commit.
- Branch: task/009-services. Commit: 5e031c2 (the last before this report).

## What changed

- **Residents can become craftsmen from the app.**
    - A resident with a confirmed number writes one profile: a name, a bio, 1 to 5 trades with one main trade, a price list, the district, the pin of where they work from, how far they go (1 to 30 km), years of experience, a picture and photos of their work.
    - It is saved as a draft or sent to review at once. Nobody else sees it until a moderator approves it.
    - "My profile" shows its status, the rejection reason, where the verification stands and what the craftsman may do next: send to review, pause, resume, close.
- **Editing a published profile.** Changing the price list or the service radius, or removing or reordering photos, keeps it public. Anything else, or a new photo, hides it until a moderator approves it again (the brief's rule).
- **Everyone can browse craftsmen.**
    - The list shows published profiles only, 20 a page.
    - Filters: trades, district, verified or not, and "who comes to me": the craftsmen whose own radius reaches the resident's point.
    - Sorts: best rated (the default), nearest, most jobs done, newest.
    - **The rating order is fair to craftsmen with a history.** A newcomer with one five-star review ranks under a craftsman with forty reviews averaging 4.8, and above one with no review. Residents still read the plain average ("4.6" from 23 reviews).
    - A craftsman's page shows trades, prices in pounds and piasters, work photos, rating, jobs done, the verified badge and "member since". The pin is rounded to about 100 m.
    - "Show me the number" gives the number and a WhatsApp link. It now shares one limit with properties: 30 an hour per resident for all kinds together.
    - The app gets the trades (with icons), the price units, the districts and the limits from one cached endpoint.
- **The verified badge.**
    - A craftsman sends the two sides of their national ID, and optionally a photo holding it.
    - The images are private. They never get a public file, they are stripped of location and camera data, and only moderators open them, through a 5-minute link that is logged each time.
    - A moderator verifies or refuses with a reason (unclear photo, name mismatch, expired ID, or free text). The craftsman is told in their language and may ask again after a refusal.
    - **The images are deleted 30 days after the decision**, by a daily job. The decision, who made it and when stay in the activity log, with a line saying the images are gone. Deleting the account deletes them at once.
    - The badge is apart from review: an unverified profile can be published.
- **The admin panel has الصنايعية** under المحتوى.
    - A list with a tab per status, filters by trade, district and verification, and a tab **طلبات التوثيق** with the requests waiting, oldest first.
    - A craftsman's page: photos, prices, the exact pin, the owner (number masked; "show number", logged), the verification, the status history, and the moves allowed now.
    - Craftsmen appear in المراجعة and in the dashboard's محتاج قرارك, beside properties. A profile whose verification waits is flagged.
    - Moderators approve profiles and verification. Data entry can look but not act. Sales does not see craftsmen.
- **Task 008's code is shared now** (section 0 of the brief). The transition, the edit rule, the contact reveal, the owner's status fields, the rounded location, the review notification, the policy answers and the panel's review helpers are written once and used by real estate and craftsmen. Places and used items will reuse them.
- **Demo craftsmen** have a drawn portrait and two work photos, ratings and jobs for most, and about 60% of the published ones are verified.
- **Fixed on the way:** seeding a fresh `testing` database after using the panel failed on a stale permissions cache; the roles' seeding now reads the rows that are there.

## Decisions for the owner

1. **How the shared code is shaped** (DECISIONS 119, ADR 0009).
    - Done meanwhile: Moderation has one shared transition that each domain's own Action calls. ADR 0008 had said each domain would copy the transition instead.
    - Costs:
        - as done: one place to change a rule of moderation; Moderation's code writes the moderation columns of other domains' tables, only when their own Action hands it the row;
        - the other way (copy per domain): no code crosses domains, and four copies to keep the same.
2. **A closed profile stays closed** (DECISIONS 120, OPEN_QUESTIONS 11).
    - Done meanwhile: archive is final, as for a property, and an account has one profile. A craftsman who archives cannot open another through the app; pausing is how to stop for a while.
    - Costs:
        - as done: a craftsman who closes by mistake needs you to fix it by hand;
        - a "reopen" move: about a day of work; it brings the profile back as a draft with its rating and reviews.
3. **The ID images do not go through the normal upload** (DECISIONS 122).
    - Done meanwhile: the brief said "as uploads". Normal uploads get two public sizes at once, so the images are sent straight to the verification endpoint instead, as a multipart form.
    - Costs:
        - as done: the app sends up to three photos in one request instead of three;
        - through uploads: an ID would have a public file for a while, even at an unguessable address.
4. **The numbers of the rating order** (DECISIONS 121, OPEN_QUESTIONS 12).
    - Done meanwhile: every craftsman starts as if they had 5 reviews of 4 stars.
    - Costs:
        - a higher count (say 10): newcomers rise more slowly, history counts more;
        - a lower one (say 2): a few good reviews are enough to lead.
        - Changing them is one config line and a small migration.
5. **One limit for asking numbers, all kinds together** (DECISIONS 123).
    - Done meanwhile: 30 an hour per resident across properties and craftsmen. It was 30 for properties alone.
    - Costs:
        - as done: someone comparing many craftsmen and flats in one hour reaches the limit sooner;
        - a limit per kind: each new kind adds 30 more numbers an hour to whoever collects them.
6. **Who may do what with craftsmen** (DECISIONS 124).
    - Moderators: see, approve, reject, take down, verify, open ID images.
    - Data entry: see only.
    - Sales: nothing.
    - A super admin can change all of it on the roles screen.
7. **The sidebar says الصنايعية** (the brief's word). The approved design says الصنايعية والخدمات. One word in `lang/ar/admin.php` if you prefer the design's.

## The owner's steps

1. After the deploy runs the migration, run `php artisan db:seed --class=ReferenceDataSeeder --force` once, so the existing roles get the craftsmen's permissions. Seeding takes nothing away.
2. Make sure the scheduler runs (`php artisan schedule:run` every minute) and the worker listens to `default,media`: the ID images' daily cleanup runs at 03:30 UTC on the `media` queue.
3. No new env names. The rating's numbers and the 30 days are in `config/awez.php`.
4. Check after the deploy:
    - a moderator sees الصنايعية with the tab طلبات التوثيق, and craftsmen in المراجعة;
    - a data entry admin sees الصنايعية without the tab or any button;
    - `GET /api/v1/services/options` answers with the trades and districts;
    - `php artisan schedule:list` shows `DeleteDecidedVerificationDocuments`.

## Verification

**`sail composer check`:** Pint, Rector and Larastan (max, no baseline, no ignores) pass. Pest passes 1,967 tests with 7,067 assertions. `main` had 1,761; this task adds 206:

| File | Tests | What it proves |
| --- | --- | --- |
| `Unit/Domains/Moderation/ContentEditPolicyTest` | 6 | fields that keep content public; any other field; a new file against a removed or moved one; an empty edit |
| `Unit/Domains/Services/ProviderRatingTest` | 16 | the plain average and its rounding; the Bayesian score for a newcomer, an established craftsman and an unrated one; the SQL's two values in order; refused priors |
| `Unit/Domains/Services/VerificationFlowTest` | 12 | every verification status × action against a separate specification |
| `Services/OwnerProviderTest` | 67 | create as draft or to review; trades, prices to the piaster, the exact pin; photos from uploads; status, owner, badge, rating and availability never taken from the craftsman; phone required; one profile per account; 21 invalid inputs with Arabic messages; the edit rule (each field that stays public, each that does not, new against removed or reordered photos, removed files deleted); no-op edits; paused and rejected changes; a closed profile; every owner endpoint; guests |
| `Services/PublicProvidersTest` | 32 | published only; the public shape with nothing of the account in it; ID images never shown; 404s; cursor pages; each filter; "reaches the point" by each craftsman's own radius and the 30 km cap; each sort; the rating order read from the expression index, whose constants equal the config; the options and their cache; contact (number, hidden, none, guest) and the limit shared with properties |
| `Services/ProviderLifecycleTest` | 8 | each Action's move and columns; reasons required; `action_not_allowed`; the two logs; events after commit; the craftsman's notification in their language |
| `Services/ProviderOwnershipTest` | 11 | with real tokens: B never sees A's unpublished profile (404, five statuses); no owner route lets B change A's profile, lists, photos or verification; A's uploads and photos are refused to B; the policy per status; a craftsman cannot verify themselves |
| `Services/ProviderVerificationTest` | 25 | images stored privately, cleaned, with no size and no public file; the optional third photo; the log; invalid files with Arabic messages; all images or none; a refused request's images survive a failed retry; refused states; approve and reject with who, when, log and notification; asking again replaces the images; events after commit; deletion at 30 days exactly, rows and files, keeping the decision and other photos; the job twice; the schedule; deletion with the account; no API answer shows the images |
| `Admin/ProvidersResourceTest` | 27 | الصنايعية per role; no create or edit page; status tabs and the three filters; طلبات التوثيق for those who decide, oldest first, without closed profiles; the page (prices, pin, masked owner, history, Western digits); moves per status; approve, reject, take down into the log; data entry reads only; "show number" logged without the number; an ID image through a signed link, logged, never another craftsman's; verify and refuse with reasons in the craftsman's language; the kind in المراجعة and in محتاج قرارك |
| `Unit/Support/Geo/PointTest` | +1 | rounding a point |
| `Admin/AdminPermissionsTest` | +1 | roles seeded from the rows that are there, not from a stale cache |

- **Task 008's tests:** all pass. One line changed: `ReviewQueueTest` lists the review kinds, and the list now has `providers` beside `properties`. It is the new kind, not the refactor. No namespace or import edit was needed: the classes its tests name (`PropertyReviewed`, the `Property*` events, the Actions, the panel classes) kept their names.
- Other adjusted tests: the new foreign key's delete rule (`SchemaTest`), the moderator's seeded permissions, the sidebar per role, and the account routes' parameters (`provider` beside `property` and `upload`).
- **Mutation testing** (`sail composer test:mutate`): 168 mutations in 9 files, score 100%. New under it: `ContentEditPolicy`, `ContentEdit`, `ProviderRating`, `VerificationFlow`.
- **Coverage** of `app/Domains`: 97.5% (1,937 of 1,986 lines); Services 98.7%, Moderation 99.4%. Measured before the last small fixes.
- **Tests first:** the three pure rules (edit policy, rating, verification flow) had their tests written before them. The refactor of section 0 was proved by task 008's existing tests, run after each move. The API and panel tests were written right after each piece's code, in the same commit, not strictly before it.
- **Size of the sharing:** 1,350 lines of shared code in 27 new files. Real estate's own code shrank by 599 lines (764 removed, 165 added, in 33 files). Craftsmen: 3,547 new lines in 78 files, of which the status Actions, the listener, the notification, the policy's API answers, the review kind and the page's moderation buttons are configuration of shared pieces.
- **Migrations on `testing`:**
    - `migrate:fresh --seed` succeeded: 40 demo craftsmen with 120 photos, 26 rated, 18 verified, 56 price lines; 90 property photos as before;
    - `migrate:rollback --step=1` removed this task's migration (4 columns, 4 indexes, the radius check: all gone);
    - `migrate` applied it again (all back).
- **API docs:** `sail composer docs` generated without errors; the 12 new endpoints are under "Craftsmen".

**Real run** on the worktree's own stack (http://localhost:8033, its own database, fake sign-in on, a queue worker on `default,media`):

- A resident signed in (`fake:` token), confirmed a number with the code from `storage/logs/phone-verification.log`, and uploaded three photos.
- They created a profile with a picture, two work photos and `submit: true`:
  ```
  POST /me/provider -> 201 {"status": "pending_review", "allowed_actions": ["archive"], "location": {"lat": 30.381234, "lng": 30.526789, "exact": true}, "service_radius_km": 8, "verified": false, "rating": {"average": null, "count": 0}, "is_available": false}
    trades [["سباك", true], ["كهربائي", false]]
    prices [["المعاينة", {"amount": "100.00", "currency": "EGP"}, null, "visit"], ["تغيير خلاط", {"amount": "150.50", "currency": "EGP"}, {"amount": "250.75", "currency": "EGP"}, "job"]]
  second POST /me/provider -> 409 provider_exists {"status": "pending_review"}
  in the public list before approval: False | guest GET /providers/{id}: 404
  ```
- A moderator approved it (through `ApproveProvider`, in the panel's context). Then:
  ```
  in the public list after approval: True (first by newest)
  guest detail: location {"lat": 30.381, "lng": 30.527, "exact": false}, member_since "2026-12-04"; three photos 1600×1200, processed
  notification: {"type": "provider_approve", "title": "ملفك اتنشر", "body": "ملفك «الأسطى سيد السباك (تجربة)» بقى ظاهر للناس.", "reason": null}
  ```
- Filters and sorts on the demo data plus this profile:
  ```
  all published: 33 | trade plumber: 5 | plumber or electrician: 8 | district: 6 | verified=true: 19 | verified=false: 14
  reaching the city centre: 31 | reaching a point 20 km north: 0 | 40 km north: 0
  sort=rating (default): [(4.5, 40 reviews), (4.5, 23), (4.5, 23), (4.6, 9), (4.6, 5), (4.6, 5)]
  sort=jobs_done: [59, 58, 46, 40, 35, 33] | sort=newest: the new profile first
  sort=nearest from the new profile's pin: the new profile first | nearest without a location: 422
  ```
  The rating order shows the point: 4.5 from 40 reviews ranks above 4.6 from 5.
- Verification:
  ```
  POST /me/provider/verification -> 200 {"status": "pending", "requested_at": "2026-12-04T18:40:57Z", "decided_at": null}
  again while waiting -> 409 verification_not_allowed {"verification": "pending"}
  stored: 2 images (front, back) on the private disk; on the public disk: false; sizes made: none
  the moderator's signed link -> 200 image/jpeg | with its signature changed -> 403 | without one -> 403
  approved by the moderator -> verified; notification {"type": "provider_verification_verified", "title": "ملفك اتوثّق", ...}
  guest sees verified = true, and nothing of the images; verified=true lists the profile
  ```
- The ID cleanup with the clock moved:
  ```
  after 29 days: deleted 0, images left 2
  after 30 days (the job): images left 0, files left 0, work photos kept 2, still verified
  run again: deleted 0
  the profile's log: submit (craftsman) | approve (moderator) | verification_requested (craftsman) | verification_approved (moderator) | verification_documents_deleted (the system)
  ```
- Contact and edits:
  ```
  POST /providers/{id}/contact -> 200 {"phone": "+201022622580", "whatsapp_url": "https://wa.me/201022622580"} | guest -> 401
  another resident PATCH /me/provider -> 404
  PATCH radius and prices -> 200 published | pause -> paused | resume -> published
  PATCH bio -> 200 pending_review; in the public list: False
  pause while pending review -> 409 action_not_allowed {"allowed_actions": ["archive"]}
  ```
- **The panel:** not driven in a browser this time, so there are no screenshots. Role access comes from the tests, which request the real pages:
    - الصنايعية (list and a craftsman's page): 200 for super admins, moderators and data entry, 403 for sales;
    - طلبات التوثيق and every button: moderators and super admins only;
    - المراجعة shows the kind الصنايعية to moderators and super admins.

**EXPLAIN** on the worktree's dev database with the demo rows copied to 20,041 profiles (15,050 published) spread over about 55 km, analyzed, then the copies deleted:

| Sort | Plan | Execution |
| --- | --- | --- |
| rating (default) | Index Scan Backward on `providers_published_rating_index`, 21 rows read | 0.74 ms |
| jobs_done | Index Scan Backward on `providers_published_jobs_done_index`, 21 rows | 0.21 ms |
| newest | Index Scan Backward on `providers_published_newest_index`, 21 rows | 0.17 ms |
| nearest, reaching the city centre | published rows by index, the `ST_DWithin` tests on all 15,050, distance for the 5,383 that reach, top-N sort | 1,025 ms |
| rating, one trade, verified, reaching the centre | `provider_trades_trade_id_index` (1,544 rows), then each profile by index, top-N sort of 217 | 28 ms |
| rating, a later page (the cursor's condition) | the same index scan, 5,357 rows passed over before the page | 21 ms |

## What the review found

The PR was reviewed against the brief and CLAUDE.md's invariants before merging, by a reviewer who did not write it:

- **Ownership:** the craftsman's routes take no id (`me/provider`); the public page answers 404 for an unpublished profile that is not the requester's. Tests use real tokens. Nothing found.
- **Phone numbers and private data:** the public profile carries no account id, email or number; the ID images sit in a private collection with no sizes and no URL. The review added one test that searches the list, the page and the options for the owner's number (four forms), id and email.
- **Money, time, PostGIS:** prices are decimal strings from `Money`; the rating is computed from integers; "reaches the point" and distances are computed by PostGIS. Nothing found.
- **Jobs:** the ID cleanup takes no payload, is unique, and finds nothing on a second run. Nothing found.
- **Moderation and API stability:** task 008's endpoints and tests are unchanged apart from one expectation (the review kinds now include craftsmen). The `contact` budget is now shared across kinds (DECISIONS 123).
- **Existing data:** the new check on the service radius (1 to 30 km) fits the main checkout's demo craftsmen (3 to 15 km).
- Not checked by the review: the panel in a real browser. Its pages and buttons are covered by tests that request the real pages.

## Not done and follow-ups

- **`nearest` and "reaches the point" at scale** (OPEN_QUESTIONS 10): a distance is computed for every published craftsman within 30 km, about 70 microseconds each. With every craftsman of one city in reach, that is about 70 ms for 1,000 and 1 second for 15,050. Fine for Sadat City. A stored circle per craftsman with its own index is the change if needed.
- **Deep pages** of the rating and jobs orders pass over the rows before them (21 ms at row 5,357), as real estate's price order does. Nobody pages that far in one city.
- **Reopening a closed profile** is not built (decision 2).
- **No browser run of the panel** this time; the tests cover the pages per role and every button.
- **Availability** (`is_available`) is off for everyone and not editable, as the brief says (step 4.2). The demo's craftsmen are no longer shown as available.
- **Reviews and bookings** (steps 3.1 and 3.2) will write `rating_sum`, `rating_count` and `jobs_done`. Until then only demo data has them.
- **The self-review found and fixed**, before the PR:
    - an ID image could stay on the disk with no row when a later image of the same request was unreadable;
    - ID images survived the deletion of their account;
    - a closed profile's waiting request showed in طلبات التوثيق;
    - `/me/provider` could answer from a profile loaded earlier in the request;
    - the cleanup's log entry named whoever was signed in as its cause, instead of the system.
- Out of scope, as the brief says: text search (2.6), chat (2.8), bookings and reviews (3.1, 3.2), craftsman mode (4.2).
- **Housekeeping** at the start: task 008 marked done in the index and in `PROGRESS.md`; rows 009 to 013 added with their briefs and `RUN-008-013.md`. The main checkout's untracked copies of those briefs are identical to the ones in this PR and can go once it merges.

## Deploy notes

- **Migration** `2026_12_04_100000_add_provider_verification_columns_and_public_indexes`: four nullable columns on `providers` (the verification request and its decision), a check on the service radius (1 to 30 km; existing rows are within it), three partial indexes on published profiles (one an expression index for the rating order) and one on the decision date. Quick at today's size.
- **New scheduled job:** `DeleteDecidedVerificationDocuments`, daily at 03:30 UTC, on the `media` queue.
- **New service provider:** `ServicesServiceProvider` (route binding, the rating's constants, the listeners, the options cache).
- **No new packages. No new env names.** New config: `awez.services.rating` and `awez.services.verification.documents_kept_days`.
- **Roles:** re-seed reference data once to add the new permissions to the existing roles (the owner's steps).
- **API:** additions only. One behaviour changed: the hourly limit on asking numbers now counts properties and craftsmen together (decision 5).
