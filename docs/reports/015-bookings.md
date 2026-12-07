# Report 015: Bookings

- PR: #27 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/27). CI: see the PR.
- Branch: task/015-bookings.

Nothing was stopped: no new package, no invariant changed, no real account touched.

## What changed

**For a resident**

- **Book a viewing**: `POST /api/v1/properties/{property}/viewings` with a time and an optional note. **Book a craftsman's visit**: `POST /api/v1/providers/{provider}/bookings` with a time, where to come (words, a pin, or both), an optional note, an optional estimated price and an optional `request_reply_id` when it comes from a reply to a request. Both need a confirmed number.
- A time must be in the future, at most 30 days ahead, and between 9:00 and 21:00 on Cairo's clock (settings). One open booking per property or craftsman and five open bookings in all (settings).
- **For a brokered property the other side is the platform**: the booking has no counterpart, the response names "عاوز إيه" and nothing of the owner, and **the lead (channel `viewing`) is written in the same transaction** (invariant 2). If the lead cannot be written, no booking remains.
- **Following it**: `GET /api/v1/me/bookings` (mine), `GET /api/v1/me/bookings/incoming` (on my property or to me as a craftsman), both with pages and `status`; `GET /api/v1/bookings/{booking}` for the two sides, with the timeline and `allowed_actions` for the caller.
- **Moving it**: `POST /api/v1/bookings/{booking}/{move}` where the move is `confirm`, `decline`, `cancel`, `on-the-way`, `start`, `complete` or `no-show`. The state machine decides; a move that is not allowed answers 409.
- **A new time**: `POST /api/v1/bookings/{booking}/reschedule` with the time and a reason, while the booking is requested or confirmed. The resident moving a confirmed booking sends it back to be accepted again; the other side moving it leaves it confirmed.
- **A completed visit adds one to the craftsman's `jobs_done`**, in the same transaction, once.
- **Where to come is shown to the craftsman only after confirming** (and hidden again if the booking is cancelled or declined).
- A property or craftsman that is not published, whose owner is not active, or across a block (whoever blocked) answers 404.

**The system**

- Every 15 minutes: a booking nobody answered is declined 24 hours after it was last asked for, or 2 hours before its time, whichever comes first (settings). The timeline says the system did it.
- Every hour: a confirmed viewing a day past its time is flagged as needing an outcome. It is never completed automatically.
- Deleting an account ends its open bookings (cancelled or declined); the rows stay.

**For the owner and the team**

- **الحجوزات** under النشاط: every booking with filters (kind, status, date, brokered) and its timeline. Moderators and super admins read all of them. Two tabs: brokered viewings waiting for an answer, and viewings that need an outcome.
- **The sales team runs brokered viewings**: confirm, decline, complete, no-show and a new time, as the platform, each written in the timeline and in سجل النشاط with who did it. "إظهار رقم الساكن" shows the resident's number for a brokered viewing; the log records that it was shown, never the number.
- **العملاء المحتملين**: a read-only list of leads (channel, property, resident with the number masked, date, corrections) for sales and super admins.
- **The leads chart on the dashboard**: leads a week for 8 weeks, by channel.
- **إعدادات الحجوزات** (super admins): the hours of the day, how far ahead, the two limits, and the two waits of the system.

## Decisions for the owner

All in DECISIONS 158, marked **Review**.

1. **No phone number in a booking.** Each side reaches the other through "show number" on the property or the craftsman, and the resident's number is not given to the owner or the craftsman at all. The other way: a confirmed booking shows each side the other's number. Cost of the way taken: an owner who wants to call the resident before a viewing cannot (OPEN_QUESTIONS 33).
2. **The resident moving a confirmed booking needs the other side's yes again; the other side moving it does not need the resident's** (the resident may cancel). The brief asks for this; the other way (every new time needs a yes) would make a craftsman who is running late wait for an answer.
3. **One endpoint and one Action for every move** (`POST /bookings/{booking}/{move}`) instead of seven. The URLs are the same as the brief's.
4. **The wait for an answer restarts** when a booking goes back to `requested` after a new time.
5. **Nobody is marked as not having come before the booking's time.**
6. **A viewing past its time is flagged, never completed.** The panel acts on brokered ones only; an owner's own viewing waits for the owner, who is not told until notifications exist (OPEN_QUESTIONS 34).
7. **Where to come is exact and never shown in the panel**, not even to super admins.
8. **A booking's notes are not passed through the contact filter**, unlike a request: one known account reads them.
9. **The timeline names sides, not people** (`resident`, `counterpart`, `platform`, `system`). Which member of staff answered is in the panel and the admin log only.
10. **Deleting an account ends its open bookings**, except a visit in progress, which only the craftsman on site ends.
11. **Permissions**: moderators read every booking; sales read and run brokered viewings only and may see the resident's number there; nobody in the panel moves a booking that has a counterpart.
12. **The leads chart counts weeks from Saturday on Cairo's clock** and leaves out corrections and the leads they void.

## The owner's steps

None. After the merge the dev database gets one migration and one settings migration, and the roles are seeded again (the new permissions).

## Verification

The gate, in pieces on this machine (the same commands as `sail composer check`, with PHPStan and Pest limited to two workers):

- Pint: nothing to fix. Rector `--dry-run`: no changes. PHPStan (max): 0 errors.
- Pest (unit, feature, arch): **2,957 passed**, 15,884 assertions, 607 s (one failed in the full run: an older real-estate test whose factory sometimes drew the very price the test then sets; its starting price is now fixed and the file passes). Before this task: 2,824.
- `sail composer docs`: no error; the new endpoints are in the docs.
- Mutation testing of the pure rules (`BookingStateMachine`, `BookingTransition`, `BookingWindow`, `BookingMoves`): 65 mutations, score 100%.

Tests added:

- `tests/Unit/Domains/Bookings/BookingWindowTest.php` and `BookingMovesTest.php`: the hours to the minute on Cairo's clock, the 30 days to the second, which moves each side has in each status; one more row in the state machine's table (`confirmed → requested`, the resident only).
- `tests/Feature/Bookings/BookViewingTest.php`, `BookVisitTest.php`: creating, the limits, the times refused and why, one's own listing, blocks both ways, unpublished and suspended owners, the reply a visit comes from, **the lead in the same transaction (the lead insert is made to fail and no booking remains)**.
- `MoveBookingTest.php`, `RescheduleBookingTest.php`: every move by each side, 409 for the others, `jobs_done` once, the address before and after confirming, a new time each way with the old and new time in the timeline.
- `BookingOwnershipTest.php` (invariant 1): a third account gets 404 on reading, every move and a new time; the lists hold the caller's bookings only.
- `BrokeredViewingPrivacyTest.php` (invariant 3): every booking response of a brokered viewing (create, read, lists, each move, a new time) is searched for the owner's number, id and name.
- `BookingJobsTest.php`: the two jobs, each run twice (invariant 7), and the wait that restarts.
- `tests/Feature/Admin/BookingsResourceTest.php` (23): who opens what, sales seeing brokered viewings only, each panel action with the timeline and the log, the number shown and logged without the number, leads, the chart's weeks across a clock change, the settings page.

Tests changed because the rule changed: `AdminPermissionsTest` (the new permissions of moderators and sales), `AccountOwnershipTest` (the route parameters `booking` and `move`), `SchemaTest` (the new column, its foreign key and the partial index).

### Real run (the worktree's stack, port 8031)

```
== 1. a brokered viewing: the lead, and the sales team runs it
booked: status=requested counterpart=(True, 'عاوز إيه', False) allowed=['cancel', 'reschedule']
leads for it: viewing on the brokered property
the owner reads it: 404; the owner confirms it: 404; in the owner's incoming: 0
sales: confirmed -> completed; admin log: booking_moved,booking_moved
resident reads: ('completed', [('requested', 'resident'), ('confirmed', 'platform'), ('completed', 'platform')])
== 2. an owner's viewing
booked; leads for it: 0; a second one on the same property: already_booked
an outsider reads it: 404, confirms it: 404; the resident confirms their own: 409
the owner confirms: ('confirmed', ['cancel', 'complete', 'no-show', 'reschedule'])
the owner's own property: action_not_allowed; at night: ('bad_booking_time', 'outside_hours')
== 3. a craftsman's visit, start to end
booked; the craftsman reads address before confirming: (None, True)
  confirm -> ('confirmed', 'عمارة 12 شقة 5', ['cancel', 'on-the-way', 'start', 'no-show', 'reschedule'])
  on-the-way -> ('on_the_way', 'عمارة 12 شقة 5', ['cancel', 'start', 'no-show'])
  start -> ('in_progress', 'عمارة 12 شقة 5', ['complete'])
  complete -> ('completed', 'عمارة 12 شقة 5', [])
complete again -> booking_move_not_allowed; jobs_done: 5 (was 4)
timeline: [('requested', 'resident'), ('confirmed', 'counterpart'), ('on_the_way', 'counterpart'), ('in_progress', 'counterpart'), ('completed', 'counterpart')]
== 4. a new time, each way
craftsman confirms: confirmed
the resident moves it: ('requested', '2026-12-10T15:00:00Z', 'rescheduled', 'resident')
the craftsman accepts the new time: confirmed
the craftsman moves it: ('confirmed', '2026-12-11T09:00:00Z', '2026-12-10T15:00:00Z', 'counterpart')
the resident's bookings: [('service_visit', 'confirmed'), ('service_visit', 'completed'), ('property_viewing', 'confirmed'), ('property_viewing', 'completed')]
confirmed only: 2; craftsman2's incoming: [('counterpart', 'confirmed')]
== 5. nobody answers: the system declines, with the clock moved
now: 1, 25 hours later: 1, again: 0; last step: declined by system (account: none)
the resident reads: ('declined', 'system', [])
```

In part 5 the first "1" is an old booking of the demo data (asked for two days earlier), the second is the booking made in this run. The sales team's moves were made by calling `MoveBookingAsPlatform` from the command line; the panel's buttons call the same Action and are covered by `tests/Feature/Admin/BookingsResourceTest.php` (Livewire), not by a browser session.

### Migrations

On `testing`:

- `migrate:fresh --seed`: the new columns and indexes exist, the bookings settings are there, and the new permissions are seeded.
- `migrate:rollback --step=2`: the columns, the `CHECK`s, the indexes and the settings are gone.
- `migrate`: all back.

## Not done and follow-ups

- Nobody is told about a booking yet: the events (`BookingRequested`, `BookingMoved`, `BookingRescheduled`) are dispatched after commit and wait for notifications (task 017).
- Reviews after a completed booking are task 016.
- An urgent visit (`is_urgent`) is task 018; every booking of this task is stored as not urgent.
- The rest of step 4.3 (commissions from leads, deals) is not in this task; العملاء المحتملين is its first piece.
- The panel's pages were tested through Livewire, not looked at in a browser.

## Deploy notes

- One migration: `booking_events.kind`, `actor_role`, `old_scheduled_at`, `new_scheduled_at` with their `CHECK`s; `bookings.request_reply_id` and `outcome_due_at` with indexes. One settings migration (`bookings`).
- Two scheduled jobs (every 15 minutes and hourly): the scheduler and a queue worker must run, as they already must.
- Run `db:seed --class=ReferenceDataSeeder` so the roles receive the booking and lead permissions.
- No new package, no new service, no new environment name.
