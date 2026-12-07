# Report 016: Reviews and badges

- PR: #28 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/28). CI: see the PR.
- Branch: task/016-reviews.

Nothing was stopped: no new package, no invariant changed, no real account touched.

## What changed

**For a resident**

- **Review a finished visit**: `POST /api/v1/bookings/{booking}/review` with 1 to 5 stars and an optional comment (up to 1,000 characters, no phone numbers or links). Only the booking's resident, once, for a completed visit of a craftsman, within 14 days of the moment it was completed (a setting). A viewing is not reviewed.
- **Edit it**: `PATCH /api/v1/reviews/{review}` within 48 hours of writing it (a setting). The review then says `edited`.
- **Read a craftsman's reviews**: `GET /api/v1/providers/{provider}/reviews`, newest first, in pages by cursor. The reviewer is a first name and an initial ("دينا ر."), nothing else.
- A booking's response now carries `review` (its id and stars, or null) and `can_review`.
- A review can be reported like anything else (task 014).

**For a craftsman**

- **Answer a review once**: `POST /api/v1/reviews/{review}/reply`. The answer is not edited or deleted.
- **The stars follow every change in the same transaction**: a review written, edited, hidden or restored moves `rating_sum` and `rating_count`, which the ranking of task 009 reads.
- **Badges**, in every response that shows a craftsman (`badges`) and as a filter (`GET /providers?badge=`): `verified` (موثّق), `quick_reply` (بيرد بسرعة: the median wait before the first answer of the last 20 bookings is under 30 minutes, over at least 5 answered bookings), `many_jobs` (شغلانات كتير: 20 completed jobs), `top_rated` (تقييم عالي: 4.5 or more over 10 reviews or more). Nobody sets a badge by hand: a pure class decides it from numbers, and the result is refreshed when a number behind it changes and by a job every night at 04:00.

**For the owner and the team**

- **التقييمات** under النشاط, for moderators and super admins: every review with filters (stars, hidden, reported), and **إخفاء** or **إظهار** with a reason, each written in سجل النشاط. A hidden review leaves the stars and the public list, and comes back on restore.
- **On a craftsman's page**: the stars and their count, the badges, the median answer time, and the latest 10 reviews.
- **إعدادات التقييمات** (super admins): the days to review, the hours to edit, and the six numbers behind the badges.
- A decision on a report of a review can hide it (البلاغات).

## Decisions for the owner

All in DECISIONS 159, marked **Review**.

1. **A review's words pass the contact filter** (no phone numbers, no links). The brief does not ask for it; a review is public and nobody reads it first. The other way: no filter, and reports handle it.
2. **Reports alone never hide a review**; a moderator does. Three accounts hiding a review would let a craftsman's friends bury every bad one. The other way: hide at three reports, as for requests.
3. **"بيرد بسرعة" needs at least 5 answered bookings** (a setting). The brief gives no minimum, and one fast answer would earn the badge. A booking the system declined because nobody answered counts with its whole wait; one the resident cancelled first does not count.
4. **Only a completed visit of a craftsman is reviewed**; a viewing is not (the brief says so; the table already accepts a property).
5. **The days to review count from the moment the visit was completed**, kept in a new column `bookings.completed_at`.
6. **A hidden review**: its writer still reads it, marked hidden, and may edit it inside the hours; the craftsman cannot answer it; on restore it counts with what it says then.
7. **The craftsman's answer stays as it was when the resident edits the review afterwards.** The other way: an edit removes the answer.
8. **The reviewer is a first name and an initial, with no account id.** So a resident cannot block a reviewer from a review; they report the review (OPEN_QUESTIONS 36).
9. **Editing is `PATCH /api/v1/reviews/{review}`**: the brief names no address for it.
10. **Earned badges are kept on the craftsman** and refreshed on change and every night. A changed threshold shows the next morning.
11. **All eight values are on one settings page**, though badges belong to craftsmen.
12. **Permissions**: moderators and super admins read and hide reviews; super admins edit the settings.
13. **The demo profiles' made-up stars stay**, so a demo craftsman's count is larger than the reviews listed under them.

## The owner's steps

None. After the merge the dev database gets one migration and one settings migration, and the roles are seeded again (the new permissions).

## Verification

The gate, in pieces on this machine (the same commands as `sail composer check`, with PHPStan and Pest limited to two workers):

- Pint: nothing to fix. Rector `--dry-run`: no changes. PHPStan (max): 0 errors.
- Pest (unit, feature, arch): **3,047 run, 3,046 passed**, 16,246 assertions, 618 s. The one failure was real: the review's "already answered" error had taken the code `already_replied`, which a reply to a request already uses, so the request's message was replaced. The review's error is now `review_already_answered`, and both files pass. Before this task: 2,957.
- `sail composer docs`: no error; the new endpoints are in the docs.
- Mutation testing of the pure rules (`BadgeRules`, `ReviewText`, `ReviewerName`): 84 mutations, score 100%.

Tests added:

- `tests/Unit/Domains/Services/BadgeRulesTest.php`: each badge at its threshold, one under and one over; the median of odd and even counts; the minimum of answers; no reviews.
- `tests/Unit/Domains/Reviews/ReviewTextTest.php`: the cleaned comment and the reviewer's short name.
- `tests/Feature/Reviews/ReviewsTest.php` (29): writing, who may and when, the 14 days to the second, a second review, the contact filter, the stars after each of write, edit, hide and restore, the answer once, the 48 hours, the public list (hidden ones out, the reviewer's short name only), and **ownership** (invariant 1): another resident cannot edit a review, another craftsman cannot answer it, an outsider cannot review a booking.
- `tests/Feature/Services/ProviderBadgesTest.php` (9): the badges from real bookings and reviews, the filter, the listener on an answered booking, the daily job run twice (invariant 7).
- `tests/Feature/Admin/ReviewsResourceTest.php` (13): who opens what, the filters, hide and restore with the stars and the log, a decision on a report, the settings page and its limits, the craftsman's page.

Tests changed because the rule changed: `AdminPermissionsTest` (the two review permissions), `AccountOwnershipTest` (the route parameter `review`), `RescheduleBookingTest` (a booking forced to completed now needs `completed_at`).

### Real run (the worktree's stack, port 8031)

```
== the craftsman before: ({'average': None, 'count': 0}, 0, ['verified']); place in the list by rating: 23
the booking: ('completed', None, True)
== 1. the resident reviews the visit
written: (1, {'name': 'دينا ر.'}, True)
after: ({'average': '1.0', 'count': 1}, 0, ['verified']); place: 32
a second review: already_reviewed; the craftsman reviewing: not_reviewable; a number in the comment: validation_failed
== 2. the craftsman answers, once
answer: ('آسف على التأخير، هاجي أصلّحه من غير فلوس.', False); again: review_already_answered; the resident answering: not_found
== 3. the resident edits
edit: (4, True); after: ({'average': '4.0', 'count': 1}, 0, ['verified']); place: 23
the public list, first row: (4, 'دينا ر.', True, ['comment', 'created_at', 'edited', 'id', 'provider_id', 'rating', 'reply', 'reviewer'])
== 4. a moderator hides it, then shows it again
hidden

after hiding: ({'average': None, 'count': 0}, 0, ['verified']); in the public list: False; the booking still names it: {'id': '01a25196-0b63-78ac-b8f0-b177e4419b6c', 'rating': 4}
restored; admin log: review_hidden,review_restored

after restoring: ({'average': '4.0', 'count': 1}, 0, ['verified']); in the public list: True
== 5. badges
the daily job, twice: 12 craftsmen hold an earned badge
  badge=verified: (15, True)
  badge=quick_reply: (0, True)
  badge=many_jobs: (12, True)
  badge=top_rated: (2, True)
```

The place in the list by rating goes from 23 to 32 with one star and back to 23 with four. The moderator's hide and restore were made by calling `HideReview` and `RestoreReview` from the command line; the panel's buttons call the same Actions and are covered by `tests/Feature/Admin/ReviewsResourceTest.php` (Livewire), not by a browser session. No demo craftsman holds `quick_reply`: the demo bookings are not answered fast enough, which is what the rule should say.

### Migrations

On `testing`:

- `migrate:fresh --seed`: the new columns, the `CHECK` and the indexes exist, the reviews settings are there, every completed booking has `completed_at` (0 without), and 15 demo craftsmen hold an earned badge.
- `migrate:rollback --step=2`: the columns, the `CHECK`, the indexes and the settings are gone.
- `migrate`: all back.

## Not done and follow-ups

- The craftsman is not told of a review, nor the resident of an answer: the events (`ReviewWritten`, `ReviewAnswered`) are dispatched after commit and wait for notifications (task 017).
- A viewing is not reviewed in this version.
- A changed badge threshold shows after the night's job, not at once.
- The panel's pages were tested through Livewire, not looked at in a browser.

## Deploy notes

- One migration: `reviews.edited_at` and a partial index for the public list; `bookings.completed_at` (filled from the timeline for existing bookings) with its `CHECK`; `providers.badges`, `providers.answer_seconds_median` and a GIN index. One settings migration (`reviews`).
- One scheduled job (daily, 04:00): the scheduler and a queue worker must run, as they already must.
- Run `db:seed --class=ReferenceDataSeeder` so the roles receive the review permissions.
- No new package, no new service, no new environment name.
