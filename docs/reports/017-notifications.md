# Report 017: Notifications (push)

- PR: #29 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/29). CI: see the PR.
- Branch: task/017-notifications.

Nothing was stopped. No Firebase project, key or account was used: everything was built and run with the `log` driver and with fakes. One package was added, `laravel-notification-channels/fcm` (named in `CLAUDE.md` and in the brief), which brings the Firebase client.

## What changed

**For a resident and a craftsman**

- **Every notification now reaches the phone too**: what was only written to the database (a listing approved, rejected or taken down; verification and claim decisions; a request matched; a reply received; a request closed; the outcome of a report) is also pushed, in the account's language, with a title, a body and a `data` payload: `kind`, `id`, `route` (the screen to open) and `notification_id`.
- **Bookings tell the other side**: a booking asked for, confirmed, declined, on the way, started, completed, cancelled, marked as missed, given a new time, or closed by the system because nobody answered. The side that made the change is not told.
- **Reviews**: the craftsman is told of a review (the stars, not who wrote it), and the resident of the craftsman's answer.
- **Muting**: `GET` and `PATCH /api/v1/me/notification-preferences` turn push on or off per group: my listings, requests, bookings, reviews, my account. A muted notification is still in the app's list.
- **Reading**: `GET /api/v1/me/notifications` (newest first, pages by cursor), `POST /api/v1/me/notifications/read` (some ids or all), and `unread_notifications` in `GET /me`.
- **The PWA's token**: `PUT /api/v1/me/device-token` accepts `platform: web`.

**How it is sent**

- Each push is a queued job on the `notifications` queue, dispatched after the commit with the notification's id. **The same notification is pushed once however often the job runs**: the row is claimed first (`notifications.pushed_at`). If the service cannot be reached the claim is given back and the job retries.
- **A token the service no longer knows is deleted.**
- Two drivers, chosen by `AWEZ_PUSH_DRIVER`: `log` (the default) writes the title, the body, the route and the masked token to `storage/logs/push.log`; `fcm` sends through Firebase.
- **A notification names what it is about by its public name, never a person.** A brokered viewing's notification carries the property's title and nothing of the owner or the staff member (invariant 2, tested).

## Decisions for the owner

All in DECISIONS 160, marked **Review**.

1. **Five groups to mute**: the brief's four (my listings, requests, bookings, reviews) and "my account" for the outcome of a report. News comes later.
2. **Who is told of a booking**: the side that did not make the change; the system's moves tell both. **The sales team is not pushed about brokered viewings**: they read the panel. The other way: push to every sales account.
3. **A notification never names a person**: a craftsman is told "a resident" reviewed them; a booking names the property or the craftsman's public name.
4. **The app's routes are decided here**, since the app does not exist yet: `/bookings/{id}`, `/requests/{id}`, `/properties/{id}`, `/providers/{id}`, `/places/{id}`, `/used-items/{id}`, `/reports/{id}`, `/me/provider`, `/providers/{id}/reviews`. The app's router must know them.
5. **The push is sent from the stored row and claimed before sending.** A device that fails alone (Firebase busy for that one token) is not retried; the notification stays in the app's list. The other way (retry per device) risks a second push to the devices that did receive it.
6. **Our own driver instead of the package's channel in `via()`**: the package's channel sends inside the request and knows nothing of the claim or of muted groups. The package's message class and the Firebase client it brings are what sends.
7. **`log` is not refused in production**: it sends nothing, which is safe. The deploy guide (task 021) says to set `fcm`.
8. **Nothing stored before was renamed**: each notification's data gained `group`, `subject_id` and `route`.
9. **Search alerts are not in this task** (the brief says so).

## The owner's steps

Nothing now: push works with the `log` driver. **Before push reaches real phones**, in this order:

1. Create a **Firebase project** (console.firebase.google.com), for example "Awez Eh".
2. In it, add a **web app** (Project settings → General → Your apps → Web). Keep its config (`apiKey`, `projectId`, `messagingSenderId`, `appId`): the PWA needs it, not the backend.
3. Project settings → **Cloud Messaging** → Web Push certificates → generate a key pair. The public key (**VAPID key**) goes to the PWA, not the backend.
4. Project settings → **Service accounts** → Generate new private key. This JSON file is the backend's secret: never in the repository, never in chat.
5. On the server set:
   - `AWEZ_PUSH_DRIVER=fcm`
   - `FIREBASE_CREDENTIALS=` the path of that JSON file on the server (or the JSON itself), **or** `FIREBASE_CREDENTIALS_BASE64=` the file's content in base64 (one line, for hosts like Dokploy).
6. Make sure a queue worker listens to `notifications` (`--queue=default,media,notifications`).
7. Check: sign in on the PWA, allow notifications, have a booking confirmed, and see the push arrive.

## Verification

The gate, in pieces on this machine (the same commands as `sail composer check`, with PHPStan and Pest limited to two workers):

- Pint: nothing to fix. Rector `--dry-run`: no changes. PHPStan (max): 0 errors.
- Pest (unit, feature, arch): **3,178 passed**, 17,599 assertions, 605 s. Before this task: 3,047.
- `sail composer docs`: no error; the new endpoints are in the docs under "Notifications".

Tests added:

- `tests/Feature/Notifications/PushTest.php`: **every notification class** (25 cases: each kind of content review, verification, claim, the three request notifications, the report's outcome, the two review notifications and the eleven booking news), each in Arabic and English: the stored `type`, `group`, `route`, `subject_id`, the translated title, and one push with the same title, body and payload; each again with its group muted (stored, not pushed). Then: pushed once however often the job runs; the claim given back when the service is down and the next try sending; every device of the account and only that account; unknown tokens deleted; no device, no claim; the `notifications` queue; nothing pushed for a change that is rolled back; the driver taken from the configuration; the log driver's masked token.
- `tests/Unit/Domains/Notifications/PushDriversTest.php`: the payload; the log driver's lines; the FCM driver with Firebase's client mocked (the message it builds, unknown and malformed tokens returned, a busy one not, 500 devices a call); the news of every booking move.
- `tests/Feature/Notifications/WhoIsToldTest.php`: through the API, who hears of each step of a visit, of a new time and a cancellation each way, of the system's decline (once for two runs), of a review and its answer; and **a brokered viewing: only the resident is told, and neither the stored data nor the pushes hold the owner's number, id, email or name, nor the staff member's**.
- `tests/Feature/Notifications/NotificationsApiTest.php` (21): the list and its pages, the unread count, reading some or all, **another account's notifications and preferences never read or changed** (invariant 1), validation, muting and unmuting, the PWA's token.

Tests changed because the rule changed: the tests that compared a notification's whole stored data now compare the keys of their own kind (the three new keys are checked for every class in `PushTest`); `SchemaTest` (the new foreign key's delete rule); `AccountTest` (`unread_notifications` in `GET /me`).

CI failed once on this PR, on an older test that has nothing to do with notifications: `PlacesResourceTest` read the admin log's entries with no order and compared them in order. The query is now ordered by id.

### Real run (the worktree's stack, port 8031, `AWEZ_PUSH_DRIVER=log`, a queue worker on `default,media,notifications`)

The lines are `storage/logs/push.log` without their timestamps. The craftsman has two devices, one of them with a token the log driver reports as invalid.

```
driver: log on queue notifications; the craftsman's devices: 2
== 1. a booking, step by step
booked:
Push to crafts…: طلب حجز جديد | فيه طلب حجز جديد على «الأسطى شريف عثمان». رد عليه. | /bookings/01a251b3-c438-7a9b-a970-711ed03cf8fb
the craftsman's devices after the first push: android (the invalid one is gone)
confirm:
Push to reside…: الحجز اتأكد | حجزك على «الأسطى شريف عثمان» اتأكد. | /bookings/01a251b3-c438-7a9b-a970-711ed03cf8fb
on-the-way:
Push to reside…: الصنايعي في الطريق | «الأسطى شريف عثمان» في الطريق ليك. | /bookings/01a251b3-c438-7a9b-a970-711ed03cf8fb
start:
Push to reside…: الشغل بدأ | الشغل بدأ في حجز «الأسطى شريف عثمان». | /bookings/01a251b3-c438-7a9b-a970-711ed03cf8fb
complete:
Push to reside…: الحجز خلص | حجز «الأسطى شريف عثمان» خلص. | /bookings/01a251b3-c438-7a9b-a970-711ed03cf8fb
== 2. a request matched to the craftsman, and a reply
matched (lines to the craftsman's device only):
Push to crafts…: طلب جديد يناسبك | محتاج حد يصلّح تسريب في الحمام النهارده | /requests/01a251b4-f174-7b26-a5e7-233c936627f9
accounts told of the request: 4
reply:
Push to reside…: حد رد على طلبك | أقدر آجي النهارده بعد العصر. | /requests/01a251b4-f174-7b26-a5e7-233c936627f9
== 3. the same notification again: nothing more is sent
new lines after running the job twice more: 0
== 4. the resident mutes bookings
preferences: {'listings': True, 'requests': True, 'bookings': False, 'reviews': True, 'account': True}
after a second booking was asked for and confirmed:
Push to crafts…: طلب حجز جديد | فيه طلب حجز جديد على «الأسطى شريف عثمان». رد عليه. | /bookings/01a251b5-38e9-7a97-8ddf-42d894a87d6a
the resident's list: [('booking_confirmed', True, None), ('request_replied', '/requests/01a251b4-f174-7b26-a5e7-233c936627f9', None), ('booking_completed', True, None)]
unread in /me: 6; after reading all: 0
whole tokens in the log: 0
```

The request was matched to four accounts; only the craftsman of this run has a device, so one line. In part 4 the resident muted bookings: the confirmation of the second booking wrote no line for the resident and is first in their list.

### Migrations

On `testing`: `migrate:fresh --seed`; `migrate:rollback --step=1` (the mutes table and `pushed_at` gone, the platform check back to two values); `migrate` again.

## Not done and follow-ups

- **Push was never sent to Firebase**: the `fcm` driver is tested against a mocked client only. The first real push is the owner's step 7 above.
- Search alerts (the rest of step 3.4).
- Urgent jobs that cannot be muted are task 018.
- An owner's own viewing a day past its time still tells nobody (OPEN_QUESTIONS 34).
- No panel page for notifications: the brief asks for none.
- `composer audit` reports advisories in Filament and the framework that were there before this task; updating them is a version change and needs the owner's yes (OPEN_QUESTIONS 39).

## Deploy notes

- One package: `laravel-notification-channels/fcm` ^6.2 (with `kreait/laravel-firebase` and Google's client libraries). `composer install` on the server.
- One migration: `notifications.pushed_at` and an index for the list; `device_tokens.platform` accepts `web`; the table `notification_mutes`.
- Environment names: `AWEZ_PUSH_DRIVER` (`log` or `fcm`), `FIREBASE_CREDENTIALS` or `FIREBASE_CREDENTIALS_BASE64`; optional `LOG_PUSH_PATH`.
- **The queue worker must listen to `notifications`** as well: `--queue=default,media,notifications` (`composer dev` already does).
