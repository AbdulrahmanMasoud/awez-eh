# Report 014: Reports, blocking and favorites

- PR: #26 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/26). CI: see the PR.
- Branch: task/014-reports-blocking-favorites.

Nothing was stopped: no new package, no invariant changed, no real account touched.

## What changed

**The owner's answers to the last run (section 0 of the run file)**

- Recorded in DECISIONS 156; the matching open questions are closed.
- **Suggestions come from names only**: trades, place categories, districts, and the names of published places and craftsmen. What residents searched for is never offered again; it still feeds اللي الناس دورت عليه.
- The sidebar says **المطاعم والمحلات**.

**For a resident**

- **Reporting**: `POST /api/v1/reports` on a property, a craftsman, a place, a used item, a request, a reply or an account, with a reason and an optional note. It needs a confirmed number. One open report per item, at most 10 a day. `GET /api/v1/me/reports` shows what I reported and whether it was looked at, never what was done to the other side. When a moderator decides, the reporter gets "we looked at your report".
- **A request that three different residents with confirmed numbers report is hidden at once**, until a moderator looks. Its owner still sees it, marked hidden. Listings that were reviewed before they showed are never hidden automatically.
- **Blocking**: `POST` / `DELETE /api/v1/blocks/{user}`, `GET /api/v1/me/blocks`. After a block: the blocked account's listings leave my lists and searches; neither of us sees the other's requests in the feeds; they cannot open or answer my requests; their earlier replies leave my view; neither can ask for the other's number; a request is never sent to an account on the other side of a block. Neither is told.
- **Favorites**: `PUT` / `DELETE /api/v1/favorites/{type}/{id}` for a property, a craftsman, a place or a used item; `GET /api/v1/me/favorites` (with `type`). Something that is no longer public stays in the list, marked unavailable. Every list and page carries `is_favorite`.
- `GET /api/v1/me/request-replies` is the new name of `GET /api/v1/me/replies`.

**For the owner and the team**

- **البلاغات** in the panel (moderators and super admins): one row per reported item, the most reported first, with its owner (number masked), how many reports, and whether the reports hid it. Three buttons: read the reports, "مفيش مشكلة" (closes them; what was hidden shows again), and the item's own action (إيقاف الإعلان, قفل الطلب, إخفاء الرد, إيقاف الحساب) with a required reason and a tick to suspend the owner's account too. A red count in the sidebar and a card on the dashboard.
- **إعدادات البلاغات** (super admins): reports per account per day (10) and how many reports hide a request or a reply (3).
- Every decision is in سجل النشاط with who and why.

## Decisions for the owner

All in DECISIONS 157, marked **Review**.

1. **Account ids are now in the API** where blocking and reporting need them (a listing's advertiser, a request's and a reply's writer, a craftsman's `user_id`, a place's `owner_id`). Step 2.7 said "never an account id" for replies; the brief of this task asks for it. Never for a brokered property. Cost of the other way: a block would need a second kind of id per listing.
2. **A reply is hidden only by a moderator.** Only the request's owner can see a reply, so only one account can report it, and three reports never come. The other way (hide on the first report) lets one owner silence every answer.
3. **One permission (`View:Reports`) covers reading the queue and deciding it.** Suspending the owner from there still needs `Suspend:User`. The other way is a second permission for deciding; nobody would hold one without the other.
4. **What a block does not do**: the blocked account's own page still opens by its link, the totals of the global search may count its rows, and the suggestions may still name its place. Fixing the totals costs a second filtered count per kind per search.
5. **`me/replies` was renamed `me/request-replies`**, as the brief names it. A rename inside `/api/v1`, acceptable only because no app uses the API yet.
6. **Favorites are limited to 500 an account**, in configuration, not on a settings page.
7. **After "nothing wrong", the same residents may report the item again**, and three new reports hide it again. The other way (never hide twice) lets a cleared request stay up whatever it turns into.
8. **A newly approved place or craftsman is suggested up to 10 minutes later** (the names are cached).

## The owner's steps

None. After the merge the dev database gets one migration and the roles are seeded again (the moderators' new permission).

## Verification

The gate, in pieces on this machine (the same commands as `sail composer check`, with PHPStan and Pest limited to two workers):

- Pint: nothing to fix. Rector `--dry-run`: no changes. PHPStan (max): 0 errors.
- Pest (unit, feature, arch): **2,824 passed**, 14,904 assertions, 522 s. Before this task: 2,779.
- `sail composer docs`: no error; the new endpoints are in the docs.

Tests added:

- `tests/Feature/Moderation/ReportsTest.php` (19): storing, one open report, the confirmed number, 404 for what the caller cannot see and for their own, the daily limit, hiding at three reports from confirmed accounts only, reviewed content never hidden, a reply hidden and restored with the count, one decision for every open report with the log and the notifications, restoring, acting with a reason and suspending, reporting an account, "my reports" for me only, and a hidden request told to nobody, found nowhere and answered by nobody.
- `tests/Feature/Identity/BlocksTest.php` (10): block, list, lift; my blocks only; no blocking oneself, an admin, the platform or a suspended account; listings hidden from the blocker in the four lists, their searches and the global search, and from nobody else; no id on a brokered property; requests hidden both ways and no reply across a block; earlier replies hidden from the owner; no number either way with the same answer as "no number"; matching skips the pair whoever blocked; blocks deleted with the account.
- `tests/Feature/Favorites/FavoritesTest.php` (9): save and remove twice, every kind and nothing else, unpublished and unknown ids, sign-in, the limit, the list with one unavailable and `type`, `is_favorite` for the caller, a guest and another account, **one query for a page of 13**, favorites deleted with the account.
- `tests/Feature/Admin/ReportsPageTest.php` (15 with data sets): who opens البلاغات, the default permissions, one row per item with the number masked, the reports of an item, dismissing a hidden request, taking a listing down with a reason and suspending, hiding a reply, no suspending without `Suspend:User` even if sent, the dashboard count, إعدادات البلاغات saved and logged and kept from the other roles.
- Search suggestions rewritten for names only (`SuggestSearchesTest`).

Tests changed because the rule changed: the privacy tests of the four kinds and of search no longer treat the owner's account id as a secret (decision 1); a claimant's id, every number and every email still are. `AccountOwnershipTest` lists the three new route parameters and says why each is safe.

Ownership (invariant 1): `user_blocks` and `favorites` are reached only through the caller's own account (`me/blocks`, `me/favorites`, and `blocks/{user}` / `favorites/{type}/{id}`, which write the caller's rows only). The tests "shows a resident their own blocks only", "lists my reports and their outcome, and nobody else's" and the favorites list with someone else's favorite prove it.

### Real run (the worktree's stack, port 8031)

```
phones set
== 1. a request, reported by three residents
request 01a24fb8-8ff2-7b9d-ab70-740f54a5886f; r1 sees it in the feed: True
  r1 reports: 201
  r2 reports: 201
  r3 reports: 201
  r1 reports again: not_found
after 3 reports: in r2's feed: False; r2 opens it: 404; owner reads hidden=True
== 2. a moderator finds nothing wrong
queue rows for it: 3; decided: 3
after dismissal: in r2's feed: True; owner reads hidden=False
r1's reports: [('request', 'dismissed')]
r1's notifications table: 3 report_reviewed rows
== 3. a block
r1 replies: 201; r2 replies: 201
owner sees 2 replies; blocks r1: 200
owner now sees 1 reply; blocked list: 1
owner's next request: r1 replies -> 404, r1 opens it -> 404, r3 replies -> 201
== 4. favorites
save a property: 204; a used item: 204; again: 204
is_favorite on the list: [True], for a guest: [False]
item sold
my favorites: [('used_item', False, False), ('property', True, True)]
item restored
```

The moderator's decision in this run was made by calling `DecideReports` from the command line; the panel's buttons call the same Action and are covered by `tests/Feature/Admin/ReportsPageTest.php` (Livewire), not by a browser session.

### Migrations

On `testing`:

- `migrate:fresh --seed`: `user_blocks` and `requests.hidden_at` exist, the two moderation settings are there, and the two new permissions are seeded.
- `migrate:rollback --step=2`: the table, the two columns, the `CHECK`, the index and the settings are gone.
- `migrate`: all back.

## Not done and follow-ups

- Reports of messages and reviews: the kinds join with chat (step 2.8, not in this run) and reviews (task 016). The schema accepts them already.
- "Cannot book with them" across a block is task 015's, where bookings are built; `Blocks::between` is ready for it.
- The time the suggestions take with 2,000 + 2,000 names in memory was not measured against the 50 ms budget of step 2.6.
- No demo reports, blocks or favorites were added to the demo seeder.
- Chat (step 2.8) is not in the run of tasks 014 to 021.

## Deploy notes

- One migration: `requests.hidden_at`, `request_replies.hidden_at`, the table `user_blocks`, a `CHECK` on `reports.reportable_type` and a partial index on open reports. One settings migration (`moderation`).
- Run `db:seed --class=ReferenceDataSeeder` so the roles receive `View:Reports` and `View:ReportSettings`.
- No new package, no new service, no new environment name.
