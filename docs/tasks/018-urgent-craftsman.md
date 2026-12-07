# Task 018: Craftsman mode and "a craftsman in 30 minutes"

- **Branch:** `task/018-urgent-craftsman`. **Depends on:** task 017. **Steps:** 4.2 and 3.3 (expand both first).

## Why

A pipe bursts at night. The resident needs someone now, not a list to call through. This is the feature the owner wants at launch.

## 1. Craftsman mode

- `PUT /api/v1/me/provider/availability` `{ available: true|false }`: only a published provider with a confirmed phone (and, by a setting defaulting to yes, verified). Being available needs a current location: `PUT` takes a pin too (where they are now; stored apart from the profile's base location, `current_location`, `current_location_at`).
- **Available turns itself off** after a setting (8 hours) unless renewed, by a scheduled idempotent job, with a notification.
- `GET /api/v1/me/provider/urgent-stats`: offers received, answered, accepted, average answer time.

## 2. The urgent request

- `POST /api/v1/urgent`: `trade_id`, pin (required), note, up to 3 photos. Creates a booking (`kind = service_visit`, `is_urgent = true`, `counterpart_id` null, status `requested`).
- **Dispatch** (`App\Domains\Bookings\Actions\DispatchUrgentBooking`, a queued idempotent job): the nearest **3** available providers of that trade whose service radius reaches the pin, by distance from their `current_location`, skipping blocked pairs and providers already asked. A new table `urgent_dispatches` (booking, provider, round, notified at, answered at, answer `offer|decline|timeout`, `eta_minutes`, `price` Money, unique booking + provider). Each gets an urgent push (task 017), not mutable.
- **Offers:** `POST /api/v1/urgent/{booking}/offer` (ETA in minutes, 10 to 90, and a price or "after inspection") or `/decline`, within **3 minutes** (a setting); later answers are refused.
- **Rounds:** when a round's window ends with no offer, the next 3 nearest are asked, up to 3 rounds (settings). If nobody offers, the booking is declined by the system and the resident is told, with a suggestion to post a request (task 013) instead.
- **Choosing:** the resident sees offers as they come (`GET /api/v1/urgent/{booking}`: offers with ETA, price, rating, badges, distance rounded), and accepts one: `POST /api/v1/urgent/{booking}/accept/{provider}`. In one transaction: the booking's counterpart is set, it becomes `confirmed`, the others are told it is taken. From there the normal booking flow (on the way, start, complete, review).
- The resident can cancel the urgent request at any point before accepting.
- All timing by the server's clock in UTC; tests move the clock. Race conditions tested: two acceptances, an offer arriving as the window closes, a provider turning unavailable mid-round.
- Limits: one open urgent request per resident; a setting for urgent requests per day.

## 3. Admin

- **المستعجل** under النشاط: live urgent requests with their rounds and offers, and the ones that failed (no offers), by trade and hour, so the owner sees where craftsmen are missing.
- Dashboard: available craftsmen now, by trade.

## Acceptance

- `sail composer check` green; mutation testing of the round and window rules (a pure class).
- Real run (log push driver): five demo plumbers available at different distances, one out of radius, one blocked; an urgent request; round one asks the right three; one declines, one offers; the clock passes the window; the resident accepts; the others are told; a second request where nobody answers runs three rounds and fails.
