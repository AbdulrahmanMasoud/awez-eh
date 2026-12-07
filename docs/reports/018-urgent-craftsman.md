# Report 018: Craftsman mode and "a craftsman in 30 minutes"

- PR: #30 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/30). CI: see the PR.
- Branch: task/018-urgent-craftsman. Steps 4.2 and 3.3.

Nothing was stopped. No package was added. No real account or key was used: pushes went to the `log` driver.

## What changed

**For a craftsman**

- **"I take urgent jobs now, and I am here"**: `PUT /api/v1/me/provider/availability` with `available` and, when turning it on, where they are now. Only a published profile whose account has a confirmed number and, by a setting that starts on, the verified badge. Where they are is kept apart from the profile's pin and **forgotten when availability ends**.
- **It ends by itself** 8 hours after it was last renewed (a job every 10 minutes), and the craftsman is told. Sending it again renews it and moves the pin. A profile that is paused, archived, taken down or rejected stops being available at once.
- **An urgent job arrives as a push that muting does not stop.** `GET /api/v1/me/provider/urgent` lists the jobs waiting for an answer: the trade, the note, the photos, the distance and the area rounded to about 100 m, and until when they may answer. Never who asks or the exact address before they are chosen.
- **They answer once, inside 3 minutes**: `POST /api/v1/urgent/{booking}/offer` (minutes to arrive, 10 to 90, and a price or none for "after inspection") or `/decline`. A late answer, a second answer and an answer after the resident chose are refused, each with its own code.
- `GET /api/v1/me/provider/urgent-stats`: jobs received, answered, offered on, accepted, and the average time to answer.

**For a resident**

- `POST /api/v1/urgent`: a trade, a pin, a note, up to 3 photos. One open urgent request at a time and 3 in 24 hours (a setting).
- **The nearest three available craftsmen of that trade are asked**, by distance from where they are now, computed in the database. Never one across a block, one already asked, one whose own service area does not reach the pin, or the resident's own profile.
- **Rounds**: when a round's 3 minutes end with no offer, or all three say no, the next three are asked, up to 3 rounds. With nobody left, or 30 minutes after the request was made, the system closes it and tells the resident to write an ordinary request.
- `GET /api/v1/urgent/{booking}` shows the offers as they come: the craftsman's public name, rating, badges, minutes to arrive, price, and distance rounded to 100 m. `POST /api/v1/urgent/{booking}/accept/{provider}` makes that craftsman the booking's other side and confirms it, in one transaction; the chosen one is told, and so is everyone else who was asked and did not say no. From there it is an ordinary visit (on the way, start, complete, review). The resident cancels with the booking's own `cancel`.

**For the owner, in the panel**

- **المستعجل** under النشاط: every urgent request, the latest first, with each round's lines (who was asked, how far, what they answered, the accepted one marked). Filters: still running, nobody took it, accepted, cancelled; by trade; by hour of the day; grouped by trade. Read only, for super admins and moderators.
- **The dashboard** counts the craftsmen available now, by trade.
- **إعدادات المستعجل** (super admins): the nine numbers above.

## Decisions for the owner

All in DECISIONS 161, marked **Review**.

1. **Only verified craftsmen take urgent jobs**, by a setting that starts on. Turning it off lets any published craftsman in.
2. **The first offer stops new craftsmen being asked.** The resident chooses from the offers of that round. The other way (keep asking until three offers) wakes more craftsmen for a job most of them lose.
3. **A request closes 30 minutes after it was made**, offers or not, if the resident chose nobody.
4. **The urgent push cannot be muted**; "taken", "cancelled" and "you were chosen" follow the bookings group.
5. **Availability ends after 8 hours** unless renewed, and the craftsman's place is forgotten then.
6. **A craftsman who turns availability off mid-round counts as a no** to what they had not answered; an offer already made stands.
7. **The service area is the profile's own**: a craftsman standing next to the resident is not asked if their profile's radius does not reach the pin.
8. **Everyone asked who did not say no is told the job was taken**, the ones who missed their window too. When a request ends with nobody chosen, only those who offered or could still answer are told.
9. **Moderators read المستعجل**; only super admins change its settings.
10. **Photos of an urgent request** share the limit of ordinary requests' photos (3).

## The owner's steps

Nothing now. Before the feature is used for real: the push driver must be `fcm` (report 017), and the server must run the scheduler and a queue worker all the time (task 021), because the rounds are timed by them.

## Verification

The gate, in pieces on this machine (the same commands as `sail composer check`, PHPStan and Pest limited to two workers):

- Pint: nothing to fix. Rector `--dry-run`: no changes. PHPStan (max): 0 errors.
- Pest (unit, feature, arch): **3,287 passed**, 18,624 assertions, 625 s. Before this task: 3,178.
- Mutation: `UrgentRounds` 14 mutations, **score 100**.
- `sail composer docs`: no error; the new endpoints are in the docs.

Tests added:

- `tests/Unit/Domains/Bookings/UrgentRoundsTest.php` (19): the window at its last second and the one after, the expiry, and every branch of "wait, hold, ask the next, give up".
- `tests/Feature/Services/CraftsmanModeTest.php` (14): who may be available, renewing, turning off, the pin forgotten, the end after 8 hours run twice, a hidden profile, **another account's availability never changed** (invariant 1).
- `tests/Feature/Bookings/UrgentRequestTest.php` (15): validation, the limits, photos, the right three by distance with every exclusion (out of area, blocked each way, unavailable, another trade, unverified, the resident's own profile), **another resident never reads or accepts the request**.
- `tests/Feature/Bookings/UrgentRoundsFlowTest.php` (28): offers and refusals inside and at the end of the window, the three rounds and giving up, the 30 minutes, the dispatch run many times asking nobody twice, the delayed job, **two acceptances, an offer as the window closes, a craftsman unavailable mid-round**, who is told of what, the push that ignores muting, cancelling, the stats.
- `tests/Feature/Admin/UrgentRequestsPageTest.php` (11): the page per role (200 and 403), the rows and rounds, each filter, the dashboard widget, the settings page and its log.
- `PushTest`: the five urgent notifications and the end of availability, in both languages.

Tests changed because the rule changed: `SchemaTest` (three new foreign keys), `MediaTest` (bookings now hold photos: 14 models), `AdminPermissionsTest` (two permissions), `PushTest` (the route of "nobody took it").

### Real run (the worktree's stack, port 8031, `AWEZ_PUSH_DRIVER=log`)

Seven plumbers go available through the API: five at 300 m to 4.2 km, one standing 700 m away whose profile works 6 km north and travels 2 km (out of area), one 500 m away whom the resident blocked. "The window passes" is done by moving the unanswered rows 181 seconds back and running the sweep the scheduler runs every minute. The lines under "pushes" are `storage/logs/push.log` without timestamps.

```
driver: log; window 180 s
== 1. seven plumbers turn craftsman mode on (PUT /me/provider/availability)
الأسطى حسن, 300 m away, travels 10000 m: {'available': True, 'until': '(8 hours later)'}
الأسطى علي, 900 m away, travels 10000 m: {'available': True, 'until': '(8 hours later)'}
الأسطى محمود, 1600 m away, travels 10000 m: {'available': True, 'until': '(8 hours later)'}
الأسطى سيد, 2600 m away, travels 10000 m: {'available': True, 'until': '(8 hours later)'}
الأسطى كريم, 4200 m away, travels 10000 m: {'available': True, 'until': '(8 hours later)'}
الأسطى بعيد, 700 m away, travels 2000 m: {'available': True, 'until': '(8 hours later)'}
الأسطى محظور, 500 m away, travels 10000 m: {'available': True, 'until': '(8 hours later)'}
an unverified craftsman: ('cannot_be_available', 'الملف لازم يكون موثّق عشان تستقبل طلبات مستعجلة.')
== 2. the resident asks for a plumber now (POST /urgent)
round 1 asked: r1 الأسطى حسن 299m waiting | r1 الأسطى علي 897m waiting | r1 الأسطى محمود 1595m waiting
pushes:
Push to crafts…: طلب مستعجل قريب منك | فيه ساكن محتاج سباك دلوقتي. رد خلال دقايق. | /me/provider/urgent/01a25208-b545-796c-bb6a-dfde11bcf33c
Push to crafts…: طلب مستعجل قريب منك | فيه ساكن محتاج سباك دلوقتي. رد خلال دقايق. | /me/provider/urgent/01a25208-b545-796c-bb6a-dfde11bcf33c
Push to crafts…: طلب مستعجل قريب منك | فيه ساكن محتاج سباك دلوقتي. رد خلال دقايق. | /me/provider/urgent/01a25208-b545-796c-bb6a-dfde11bcf33c
a second request while one is open: urgent_already_open
what الأسطى حسن sees (GET /me/provider/urgent): [('waiting', 'سباك', 300, {'lat': 30.371, 'lng': 30.509, 'exact': False}, ['offer', 'decline'])]
== 3. one declines, one offers, one stays silent
حسن declines: declined
علي offers 20 minutes, 250 EGP: ('offered', 20, {'amount': '250.00', 'currency': 'EGP'})
سيد, who was not asked, offers: HTTP 404
pushes:
Push to reside…: جالك عرض | فيه سباك بعت عرض على طلبك المستعجل. شوفه واختار. | /urgent/01a25208-b545-796c-bb6a-dfde11bcf33c
the resident's screen: ('choosing', [('الأسطى علي', 20, {'amount': '250.00', 'currency': 'EGP'}, 900)])
== 4. the window passes (the unanswered rows moved 181 s back, then the sweep)
rows: r1 الأسطى حسن 299m decline | r1 الأسطى علي 897m offer | r1 الأسطى محمود 1595m timeout
محمود answers late: urgent_window_closed
new craftsmen asked while an offer waits: 0
== 5. the resident accepts علي
accept: ('confirmed', 'الأسطى علي', {'amount': '250.00', 'currency': 'EGP'}, '2026-12-07T20:04:09Z')
accept again, another craftsman: urgent_closed
pushes:
Push to reside…: الحجز اتأكد | حجزك على «الأسطى علي» اتأكد. | /bookings/01a25208-b545-796c-bb6a-dfde11bcf33c
Push to crafts…: الساكن اختارك | عرضك على الطلب المستعجل اتقبل. اتحرك دلوقتي. | /bookings/01a25208-b545-796c-bb6a-dfde11bcf33c
Push to crafts…: الطلب اتاخد | الساكن اختار صنايعي تاني للطلب المستعجل. | /me/provider/urgent
rows: r1 الأسطى حسن 299m decline | r1 الأسطى علي 897m offer ACCEPTED | r1 الأسطى محمود 1595m timeout
then the ordinary visit: on_the_way in_progress completed 
== 6. two more plumbers come online; a second request nobody answers
round 1: r1 الأسطى حسن 299m waiting | r1 الأسطى علي 897m waiting | r1 الأسطى محمود 1595m waiting
after window 1: r1 الأسطى حسن 299m timeout | r1 الأسطى علي 897m timeout | r1 الأسطى محمود 1595m timeout | r2 الأسطى سيد 2592m waiting | r2 الأسطى كريم 4187m waiting | r2 الأسطى سامح 4985m waiting
after window 2: r1 الأسطى حسن 299m timeout | r1 الأسطى علي 897m timeout | r1 الأسطى محمود 1595m timeout | r2 الأسطى سيد 2592m timeout | r2 الأسطى كريم 4187m timeout | r2 الأسطى سامح 4985m timeout | r3 الأسطى رضا 5483m waiting
after window 3: r1 الأسطى حسن 299m timeout | r1 الأسطى علي 897m timeout | r1 الأسطى محمود 1595m timeout | r2 الأسطى سيد 2592m timeout | r2 الأسطى كريم 4187m timeout | r2 الأسطى سامح 4985m timeout | r3 الأسطى رضا 5483m timeout
asked in all: 7
the booking: ('unanswered', 'declined')
pushes of the second request: 7 to craftsmen, then:
Push to reside…: مفيش صنايعي متاح دلوقتي | محدش قدر ياخد طلبك المستعجل. اكتب طلبك في «عاوز إيه» والصنايعية هيردوا عليك. | /requests/new
== 7. stats and the end of availability
علي's stats: {'received': 2, 'answered': 1, 'offered': 1, 'accepted': 1, 'average_answer_seconds': 4}
after 8 hours with no renewal: ended 9 ; available now: 0, pins kept: 0
Push to crafts…: وضع «متاح دلوقتي» اتقفل | عدّى 8 ساعة من غير تجديد. افتحه تاني لو لسه متاح. | /me/provider
Push to crafts…: وضع «متاح دلوقتي» اتقفل | عدّى 8 ساعة من غير تجديد. افتحه تاني لو لسه متاح. | /me/provider
whole tokens in the log: 0
```

Round one asked the nearest three; the blocked one at 500 m and the out-of-area one at 700 m were never asked, in either request. In part 6 two more plumbers came online so that a third round had someone to ask: 3, 3 and 1, then the request failed.

The panel's page was not opened in a browser in this run: its rows, filters and roles are covered by `UrgentRequestsPageTest`.

### Migrations

On `testing`: `migrate:fresh --seed`; `migrate:rollback --step=2` (the urgent table, the columns, the checks and the settings gone); `migrate` again.

**After the merge (PR #31):** the migration failed on the main checkout's development database: ten older craftsmen held `is_available = true` from before the column meant anything, and the new check refuses an available craftsman with no place. It rolled back whole (nothing was changed). A migration dated just before it, `reset_provider_availability`, now sets everyone unavailable first; on `testing`: rollback of the three, five craftsmen set available by hand, `migrate` again, none available after. The first run's `testing` and CI databases had no such rows, which is why the gate did not see it.

## Not done and follow-ups

- **The craftsman's place is not followed live**: it is where they said they were when they turned availability on. The app must send it again as they move.
- No price for the urgent service itself and no commission (OPEN_QUESTIONS 21).
- A craftsman who offers and does not come is handled like any missed booking; nothing lowers their place in the next dispatch.
- The numbers are first guesses (3 craftsmen, 3 minutes, 3 rounds, 30 minutes): المستعجل shows whether they hold.

## Deploy notes

- One migration: `providers` (where they are now, since when), `bookings` (`trade_id`, a craftsman that may be empty for an urgent request, one open urgent request per resident), the table `urgent_dispatches`. One settings migration (`urgent`).
- Two permissions (`View:UrgentRequests`, `View:UrgentRequestSettings`): run `db:seed --class=ReferenceDataSeeder`.
- **The scheduler must run every minute** (`SweepUrgent` every minute, `EndStaleAvailabilities` every 10) and a queue worker must be up: the rounds depend on both.
- No new environment name.
