# Report 011: Second-hand marketplace

- PR: #20 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/20). CI: green on f2b721b (run 47710674728); see the PR for the report commit.
- Branch: task/011-marketplace. Commit: f2b721b (the last before this report).

## What changed

- **Residents sell used things from the app.**
    - A resident with a confirmed number lists an item: a category, a title, a description, a price, whether the price can be discussed, its condition, the district, and up to 10 photos. A pin on the map is optional.
    - It is saved as a draft or sent to review at once. Nobody else sees it until a moderator approves it.
    - "My items" lists them in every status, the sold ones included, with the rejection reason and what the seller may do next: send to review, pause, resume, mark sold, close.
    - **Changing the price or "negotiable", or removing or reordering photos, keeps a published item public.** Anything else, or a new photo, hides it until a moderator approves it again (the brief's rule).
    - **An account may hold 20 items that are not sold or closed, and add 10 in 24 hours.** You change both numbers on a new settings page, إعدادات المستعمل.
- **Sold is the end of an item.**
    - "Mark sold" takes it off the public list for good. It stays in the seller's own list. There is no "rented" for an item.
    - **A sold or closed item is history.** Nothing of it can change: no field, no photo added, removed or reordered, no move. Nobody is given the seller's number for it.
- **Everyone can browse used items.**
    - The list shows published items only, 20 a page.
    - Filters: one or more categories, condition, lowest and highest price, negotiable, district, and distance from a point (5 km unless asked, 20 km at most).
    - Sorts: newest (the default), cheapest first, dearest first, and nearest.
    - An item's page shows its photos, counts a view (once a day per account or device, never the seller's own), and shows the seller as a name, a picture, since when they joined and whether their number is confirmed.
    - **The seller's number is never in a list or a page.** A signed-in resident asks for it and gets the number and a WhatsApp link, within the same 30 an hour that covers properties and craftsmen.
    - A pin is shown rounded to about 100 m, because it is usually a home. An item without a pin shows none and is never listed as "near".
    - The app gets the categories and conditions with Arabic and English labels and an icon each, the districts, and the list of what may not be sold, from one cached endpoint.
- **What may not be sold.**
    - A short list you keep on إعدادات المستعمل: weapons, medicines, animals, counterfeit goods at first. Each entry has an Arabic and an English name.
    - Residents see it in the app. Moderators give it as a reject reason: the seller reads "الحاجة دي ممنوع بيعها هنا. الممنوع: أسلحة، أدوية، حيوانات، بضاعة مقلدة." and then the moderator's own words.
    - Nothing is detected automatically, as the brief says.
- **The admin panel has المستعمل** under المحتوى.
    - The list has a tab per status and filters by category, condition, district and negotiable.
    - An item's page shows its photos, details, pin, the seller (number masked; "show number", logged), its history, and the buttons its status allows: approve, reject, take down.
    - Admins do not write a resident's item. A moderator who wants a change rejects with a reason.
    - **المراجعة has a tab المستعمل.** Its reject form has three reasons more than the other kinds: a prohibited item, not second-hand (a shop's stock), a service and not an item. Bulk approve works there too.
- **A defect from task 008 is fixed: the second page of properties ordered by price failed.** Scrolling past the first 20 properties in "cheapest first" or "dearest first" answered an error. It works now, for properties and for used items.
- **Demo used items** have two drawn photos each.
- **Less copied code.** Six pieces the first three kinds each wrote for themselves are written once now (see "How much was configuration").
- **Housekeeping:** step 2.5 is in `PROGRESS.md`; task 011's row is `review`.

## Decisions for the owner

1. **The pin of a used item is optional** (DECISIONS 136, OPEN_QUESTIONS 17).
    - Done meanwhile: a district is required, a pin is not. The column allowed it since the data model, and the brief does not say.
    - Costs:
        - as done: a seller is not asked where their home is to sell a chair; an item without a pin never appears in "near me" or "nearest";
        - a required pin: one line; every item appears in "near me", and every seller must drop a pin.
2. **"Prohibited item" is one reject reason that names the whole list** (DECISIONS 137).
    - Done meanwhile: the seller always reads everything that is not allowed, and the moderator adds what the item was in their own words.
    - Costs:
        - as done: the moderator types "ده سلاح" if they want to say which;
        - one reason per entry of the list: about two hours; the form grows with the list.
3. **Who may do what with used items** (DECISIONS 138).
    - Moderators: see items, approve, reject, take down, show a seller's number.
    - Data entry: see items only, as for craftsmen.
    - Sales: nothing.
    - Super admins: everything, and إعدادات المستعمل.
    - A super admin can change all of it on the roles screen.
4. **A new item is a draft unless the app sends `submit: true`** (DECISIONS 136). The same as the other three kinds (run decision 12).
5. **Code of tasks 008 to 010 was changed to share it** (DECISIONS 134), as the brief asks. What a resident or an admin sees is the same. It is listed under "How much was configuration" and under the tests touched.

## The owner's steps

1. After the deploy runs the migrations, run `php artisan db:seed --class=ReferenceDataSeeder --force` once, so the existing roles get the used items' permissions. Seeding takes nothing away.
2. No new env names, no new packages, nothing new for the scheduler or the worker.
3. Check after the deploy:
    - a moderator sees المستعمل in the sidebar and a tab المستعمل in المراجعة;
    - a super admin sees إعدادات المستعمل with the two limits and the four prohibited entries;
    - `GET /api/v1/marketplace/options` answers with 9 categories, 4 conditions and the prohibited list;
    - `GET /api/v1/properties?sort=price_asc`, then the same with `cursor=` set to the answer's `meta.next_cursor`, answers 200.

## Verification

**`sail composer check`:** Pint, Rector and Larastan (max, no baseline, no ignores) pass. Pest passes 2,394 tests with 9,949 assertions. `main` had 2,234; this task adds 160:

| File | Tests | What it proves |
| --- | --- | --- |
| `Unit/Domains/Moderation/ReasonListTest` | 5 | the shared list of reasons: options in order, a kind's own reasons before "other", the list it was built from unchanged, the sentence in the reader's language, only the moderator's words for "other" or an unknown reason |
| `Marketplace/OwnerUsedItemsTest` | 45 | create as a draft or to review; photos from uploads in order; no pin; status, seller and views never taken from the request; phone required; 5 invalid inputs with Arabic messages; **the limits of 20 and 10** (and from the settings; a property is not counted); 10 photos at most; each field that stays public and each that does not; the pin set, removed, never half; new against removed or reordered photos; paused and rejected items; no-op edits; required fields not emptied; **a sold or archived item: no field edited, no photo added, removed or reordered with the files still on disk, no move by any of the five endpoints**; every seller's move; `rented` is not a route; sold leaves the list and stays in "my items" |
| `Marketplace/PublicUsedItemsTest` | 42 | published only; cursor pages; each filter alone and together; prices to the piaster; the four sorts; **each sort paged by cursor with no item lost or repeated**; the radius, its default and items without a pin; 11 unreadable filters; the five partial indexes and **the plan of the list's own queries**; the pin rounded, exact to the seller; the exact shape of an item's page; 404 for six unpublished statuses; views (once a day, per account and per address, never the seller's, the row's date untouched, apart from a property's); the options and their cache; the number for published items only, never to a guest; the shared budget of 30 an hour; **no public answer, as a guest or signed in, carries the seller's number (four forms), account id or email** |
| `Marketplace/UsedItemOwnershipTest` | 27 | with real tokens: B never sees A's unpublished item nor moves it (404 on eight routes, six statuses); B cannot change or move A's published item (403 on eight routes); each seller's own list; A's uploads and A's photos refused to B; guests on nine routes; an admin's token is a resident's through the API |
| `Marketplace/UsedItemLifecycleTest` | 14 | each Action's move, the review's columns, the first publication date kept; reasons required; sold from published or paused only; **every move refused on a sold or archived item, the moderator's too**; both logs; one event per move after commit; the seller's notification in their language, with the prohibited list in the reason; the reasons' order and words; the settings' Action |
| `Admin/UsedItemsResourceTest` | 21 | المستعمل per role (200 for super admin, moderator and data entry; 403 for sales); no create or edit page; status tabs and four filters; an item's page with a masked number and Western digits; approve, reject and take down with the marketplace's reasons in the seller's language; no button on a sold or archived item; data entry reads only; "show number" logged without it; the kind in المراجعة with its price, reasons and flags; the marketplace's reasons refused for a property; bulk approve; إعدادات المستعمل per role, saved, logged, the app's options refreshed; limits that make no sense refused |
| `RealEstate/PublicPropertiesTest` | +2 | the price sorts paged by cursor (failed before the fix) |
| `RealEstate/OwnerPropertiesTest` | +3 | a sold, rented or archived property: no photo added, removed or reordered (passed at once: task 008 already refused it) |
| `Database/DemoPhotosTest` | +1 | each demo used item's two drawn photos, once, for every category |

- **Existing tests: all pass. The ones touched, and why:**
    - `RealEstate/OwnerPropertiesTest` (008), 2 import lines: the two "too many listings" exceptions moved to Moderation with the shared limit check. Three tests added (above); no assertion changed.
    - `RealEstate/PublicPropertiesTest` (008): two tests added for the price paging defect; nothing changed.
    - `Admin/ActivityLogTest` (006), 1 line: its date filter test asked for "from tomorrow" by UTC's date, and the filter reads dates in Cairo. Between 22:00 and 24:00 UTC, Cairo's tomorrow has started, so the test failed at that hour on any branch. It now asks for two days ahead. Found because the suite was run at that hour.
    - `Admin/AdminPermissionsTest`: the moderator's seeded permissions now include the used items'; a new assertion for data entry.
    - `Admin/PanelAccessTest`: the sidebar per role now includes المستعمل and إعدادات المستعمل.
    - `Admin/ReviewQueueTest` (008), `Admin/ProvidersResourceTest` (009), `Admin/PlacesResourceTest` (010), 1 line each: the list of review kinds now ends with `used_items`.
    - `Ownership/AccountOwnershipTest`: the ids account routes take now include `usedItem`, guarded by `UsedItemPolicy`.
    - No other test of real estate, craftsmen or places changed, though their code now runs through the shared pieces (the reveal button, the settings' Actions, the reject forms, the "near" rules, the view count, the limits).
- **Mutation testing:** not extended and not run. No class under it was touched. The new pure rule (`ReasonList`) has 5 unit tests and no `mutates()`.
- **Coverage:** not measured in this task.
- **Tests first:** the price paging fix started with a failing test. The seller's API tests were written after the domain code and before the panel; the panel's tests right after the panel. So not strictly before the code, as in task 010.
- **Migrations on `testing`:**
    - `migrate:fresh --seed` succeeded: 60 demo used items (48 published) with 120 photos, the 3 marketplace settings, the 5 partial indexes;
    - `migrate:rollback --step=2` removed this task's two migrations (settings 0, indexes 0);
    - `migrate` applied them again (settings 3, indexes 5, the limit at 20).
- **API docs:** `sail composer docs` generated without errors; the 12 new endpoints are under "Marketplace".

**Real run** on the worktree's own stack (http://localhost:8035, its own database, fake sign-in on, a queue worker on `default,media`):

- **A resident created, submitted and waited.**
  ```
  GET /marketplace/options -> 200: 9 categories, 4 conditions, 7 districts; prohibited: أسلحة، أدوية، حيوانات، بضاعة مقلدة
  POST /used-items before a confirmed phone -> 403 phone_required
  after confirming the number (code from storage/logs/phone-verification.log), with 2 uploads:
  POST /used-items -> 201 draft, allowed ["submit", "archive"], 2 photos, location exact, price {"amount": "4500.50", "currency": "EGP"}
  a guest opens the draft -> 404 | another resident edits it -> 404
  POST /used-items/{id}/submit -> 200 pending_review, allowed ["archive"] | in the public list: no
  ```
- **A moderator approved it** through the review kind, in the panel's context (not in a browser):
  ```
  the queue's tab المستعمل holds the item (6 waiting)
  reject options: the 6 common ones, prohibited_item, not_second_hand, service_not_item, other
  approve -> published, reviewed by the moderator | log: admin approve
  notification: {"type": "used_item_approve", "title": "إعلانك اتنشر", "body": "إعلان «غسالة توشيبا 7 كيلو (تجربة)» بقى ظاهر للناس.", "reason": null}
  ```
- **Filters and sorts**, with the demo's 48 published items beside it:
  ```
  newest: ours first, 20 on the page, a second page of 20 with no overlap
  category[]=appliances -> 5 | two categories -> 10 | condition=good -> 8 | price 4500.50 to 4500.50 -> 1 (ours)
  negotiable=true -> ours in it | negotiable=false -> ours not in it | its district -> 13 | within 500 m -> 1 (ours)
  price_asc: 450, 750, 800, 950 ... second page 4500.5, 4750, 5600: in order across both pages
  price_desc: 434300, 429750, ... second page 10950, 9850: in order across both pages
  nearest: distances 3, 833, 1091, 1209, 1278 m, ours first
  ```
- **The page, views and the number.**
  ```
  a guest: location {"lat": 30.371, "lng": 30.509, "exact": false}, views 1, seller {name, avatar_url, member_since, has_confirmed_phone: true}
  the same guest again: views 1 | the seller: views 1, exact pin | a signed-in buyer: views 2
  the seller's number (four forms), account id and email in the list, the list by distance, the page (guest and signed in) and the options: none found
  POST contact as a guest -> 401 | signed in -> 200 with the seller's number and a wa.me link
  ```
- **Edits.**
  ```
  PATCH price and negotiable -> published, 4200.00
  PATCH title -> pending_review; a guest opens it -> 404 (the moderator approved it again)
  ```
- **Sold.**
  ```
  pause -> paused, allowed ["resume", "mark_sold", "archive"] | contact while paused -> 404 | resume -> published
  POST rented -> 404 (no such route) | sold by another resident -> 403
  POST sold -> sold, editable false, allowed []
  in the public list: no | a guest opens it -> 404 | GET /me/used-items -> the item, sold, 2 photos
  PATCH price -> 409 not_editable | remove a photo -> 409 | reorder -> 409 | remove every photo -> 409
  POST archive -> 409 action_not_allowed, allowed [] | contact -> 404 | its photos afterwards: the same two
  ```
- Not driven in a browser: the panel's pages. The tests request them per role and press their buttons.

**EXPLAIN** on the worktree's dev database with the demo's published items copied to 20,208 (70% with a pin, spread over about 50 km), analyzed, then the copies deleted. Each plan is of the query the list really runs:

| Query | Plan | Execution |
| --- | --- | --- |
| newest (default) | Index Scan Backward on `used_items_published_newest_index`, 21 rows read | 0.5 ms |
| price_asc | Index Scan on `used_items_published_price_index`, 21 rows | 0.2 ms |
| price_desc | Index Scan Backward on the same index, 21 rows | 0.4 ms |
| nearest within 5 km | the GiST index (740 candidates), distance for the 454 inside, top-N sort | 18 ms |
| nearest within 20 km | the GiST index (10,847 candidates), distance for 6,746, top-N sort | 398 ms |
| newest, one category | the newest index, 158 rows passed over for 21 | 0.4 ms |
| newest, two categories | the newest index, 71 passed over | 0.3 ms |
| newest, a condition | the newest index, 72 passed over | 0.2 ms |
| newest, negotiable | the newest index, 14 passed over | 0.2 ms |
| price_asc, a category, a price range | the price index, 414 passed over | 1.3 ms |

With categories and conditions spread this evenly, PostgreSQL reads the newest index and skips what does not match: that is cheaper than the category, condition and negotiable indexes, which it would pick for a rare value. A test checks that the category and condition indexes can serve the order when asked to.

## How much was configuration

The brief asks how much of the task was configuration of the shared pieces. Counted under `app`:

| | Files | Lines |
| --- | --- | --- |
| **Configuration of shared pieces** | 34 | 976 |
| the status Actions, the events, the listener and the notification (names and translations only) | 20 | 375 |
| the five move controllers and the contact controller (docs and one call each) | 6 | 216 |
| the review kind, the list page and the record's page in the panel | 3 | 185 |
| the policy, the provider, the view Action, the owner's resource, the options' resource | 5 | 200 |
| **New code for used items** | 26 | 1,522 |
| create, edit, the two lists, the options, the settings' Action | 6 | 418 |
| the data objects, the sort and reason enums, the settings, the requests and rules | 12 | about 560 |
| the public resource and its six controllers | 7 | about 270 |
| the panel's resource and the settings page | 2 | about 330 |
| **New shared pieces** (used by the earlier kinds too) | 8 | 355 |

- So 57% of the new files and 39% of their lines are configuration. No moderation logic was copied: nothing in the marketplace decides a status, an edit's effect, who may read, or how a reveal works.
- What is still written per kind, and looks alike: the create and edit Actions (about 60 lines each), the list Action with its filters, and the request classes. They differ in their fields, so they stay.
- **Where a copy would have been needed, the piece was shared instead**, and the earlier kinds now use it:
    - the limits on an account's listings (`EnforceListingLimits`), copied from properties otherwise;
    - the view count (`CountContentView`), copied from properties otherwise;
    - the reject reasons a kind can extend (`ReasonList`): before, the form's reasons were fixed for every kind;
    - "show number" (`RevealContentOwnerPhone` and one button in `ModeratesRecord`), which craftsmen and places each had;
    - saving settings (`SaveSettings`), which media, real estate and places each had;
    - the "near me" query rules (`NearRules`), which properties and places each had.
- The patterns held: the edit rule, the status machine, the owner's endpoints, the reveal, the notification, the review queue and the record's page took no change to fit a fourth kind.

## What the review found

The author reviewed the diff against the brief and CLAUDE.md's invariants (ownership, private numbers, money, UTC, PostGIS, Arabic normalization, idempotent jobs, secrets, moderation, API stability). It is a self-review, not an independent one:

- **Found and fixed: the second page of a price sort answered 500**, for used items as written first and for properties since task 008 (DECISIONS 135). A cursor took the last row's `price` as a `Money` object. A failing test for properties came first.
- **Found and fixed: a docblock that was not true.** `ChangeUsedItemStatus` said the status machine refuses `mark_rented` first; in fact the shared transition looks for the event's name first. Nothing asks for that move (no Action, no route), and the comment now says so.
- **Found and fixed: a test that failed two hours a day** (`ActivityLogTest`, above). Not from this task.
- **Ownership:** every seller's route asks `UsedItemPolicy::update` for the item in the URL; `me/used-items` reads from the token's account. Tests use real tokens. Nothing found.
- **Private data:** no answer carries the seller's id, email or number; the number comes only from the rate-limited reveal, for published items. The panel masks it and logs "show number" without it. Nothing found.
- **Closed items:** fields, photos (add, remove, reorder, empty) and moves are all refused for sold and archived items, by the API and in the panel, with tests for each. There is no other route to an item's photos. The same was checked for properties: already refused, tests added.
- **Money, time, PostGIS, text:** prices are `Money` in and decimal strings out; filters compare piasters; distances are PostGIS's; times are UTC; `search_text` is normalized on save as before.
- **Jobs:** none added.
- **API stability:** additions only. The properties' price sort now carries one more column inside the query; its answers are the same.
- **Existing data:** the migration adds five indexes and three settings rows. No row changes.
- **CLAUDE.md, every change** (none in "Non-negotiable invariants"):
    - "Moderated content": two sentences added, naming the new shared pieces a kind uses (`ReasonList`, `EnforceListingLimits`, `CountContentView`, `RevealContentOwnerPhone`, `NearRules`, `SortsByMoney`).
    - "Configuration": "saved through an Action that logs the changed values" now reads "saved through the domain's own Action, which calls `SaveSettings` to write and log only the changed values".
- Not checked: the panel in a real browser.

**A second review, by a reviewer who did not write the PR, before merging:**

- Read: the routes, `UsedItemPolicy`, the public resource, and the shared pieces that replaced merged code (`RevealContentOwnerPhone` and its button, `CountContentView`, `SortsByMoney`, `EnforceListingLimits`).
- **Ownership and private data:** every seller's route asks `UsedItemPolicy::update`; the public item carries the seller's public profile only, and its pin rounded. Nothing found.
- **The shared "show number" button** still asks each record's own policy (`revealOwnerPhone`) and logs without the number; a property keeps its own Action for brokered owners. Nothing found.
- **View counting** keeps the same cache key for properties as before (`property-view:…`), so no view is counted twice across the deploy.
- **Invariants in `CLAUDE.md`:** untouched.
- No defect found. Not checked: the panel in a real browser.

## Not done and follow-ups

- **`nearest` at scale** (OPEN_QUESTIONS 18): a distance is computed for every published item inside the radius: 18 ms for 454 within 5 km, 398 ms for 6,746 within 20 km. Fine for one city, as for the other kinds.
- **`condition` and `district_id` take one value**, as the brief lists them; only `category` takes several. Several conditions ("new or like new") would be a small change.
- **The category, condition and negotiable indexes** are not what PostgreSQL picks with evenly spread data (see EXPLAIN). They cost little and serve rare values; they could be dropped later if they never get used.
- **An existing database** (the main checkout's) gets the used items' photos by running `DemoPhotosSeeder` again.
- **Reports on used items** (abuse) come with step 2.9. **Chat about an item** comes with step 2.8; until then the reveal is the only contact.
- **Mutation testing and coverage** were not run (see Verification).
- Out of scope, as the brief says: text search (2.6), automatic detection of prohibited items.

## Deploy notes

- **Migration** `2026_12_06_100000_add_public_indexes_to_used_items`: five partial indexes on published used items. Quick at today's size.
- **Settings migration** `2026_12_06_100100_create_marketplace_settings`: `marketplace.active_items_per_account` = 20, `marketplace.new_items_per_day` = 10, `marketplace.prohibited_items` = four entries.
- **New service provider:** `MarketplaceServiceProvider` (the route binding, the seller's notifications, the options' cache).
- **Classes moved or removed** (no queued job or stored name refers to them): `RealEstate\Exceptions\TooManyActiveListings` and `TooManyNewListings` are now in `Moderation\Exceptions` (same error codes); `Services\Actions\RevealProviderOwnerPhone` and `Places\Actions\RevealPlaceOwnerPhone` are replaced by `Moderation\Actions\RevealContentOwnerPhone` (same log event, `phone_revealed`).
- **No new packages. No new env names.**
- **Roles:** re-seed reference data once to add the new permissions to the existing roles (the owner's steps).
- **API:** additions only (12 endpoints under `/api/v1/used-items`, `/api/v1/me/used-items` and `/api/v1/marketplace/options`).
