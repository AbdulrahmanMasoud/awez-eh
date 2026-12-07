# Task 017: Notifications (push)

- **Branch:** `task/017-notifications`. **Depends on:** task 016. **Step:** 3.4, the push part (search alerts stay for later; record).

## Why

Approvals, matched requests, replies, bookings and, next task, urgent jobs mean nothing if nobody hears about them. The PWA receives web push through Firebase; the native apps later use the same channel.

## 1. The channel

- `laravel-notification-channels/fcm` (named in `CLAUDE.md`), with the Firebase service account from `.env` (a path or base64; never committed, never logged).
- `device_tokens.platform` gains `web` (a migration).
- Every notification the code already writes to the database also goes to FCM: approved and rejected content, taken down, verification and claim decisions, request matched, reply received, every booking move, review received, report outcome. Each is one Notification class (database + fcm), in the recipient's locale, with a title, a body, and a `data` payload: the kind, the id, and the app route (`/bookings/{id}`, `/requests/{id}`, …) so the app opens the right screen.
- Sent from queued, idempotent jobs on a `notifications` queue: sending the same notification twice sends one push (keyed by the notification's id). Tokens FCM reports invalid are deleted (`CLAUDE.md`).
- A brokered property's notifications never carry the owner's name or number (invariant 2).

## 2. Preferences

- `GET/PATCH /api/v1/me/notification-preferences`: mute push per group (my listings, requests, bookings, reviews, news later). Database notifications are always written. Urgent jobs (task 018) cannot be muted while the craftsman is available.
- `GET /api/v1/me/notifications` (cursor), `POST /api/v1/me/notifications/read` (some or all), an unread count in `GET /me`.

## 3. Without Firebase yet

Everything is tested with the channel faked. A `log` push driver for local runs writes what would be sent (title, body, route, the token masked). The report lists what the owner creates in Firebase (project, web app with its VAPID key, service account) and the environment names.

## Acceptance

- `sail composer check` green; a test per notification class (locale, payload, route, preferences honoured).
- Real run with the log driver: a booking's moves and a matched request produce the expected lines; an invalid token is removed.
