# Task 015: Bookings

- **Branch:** `task/015-bookings`. **Depends on:** task 014. **Step:** 3.1 (expand it first).
- The tables, `BookingStateMachine` (mutation tested) and the append-only `booking_events` and `leads` exist since task 004 (DECISIONS 60, rescheduling recorded there).

## Why

A resident books a viewing of a property or a craftsman's visit, and both sides follow it to the end. For a brokered property, the viewing is how the resident reaches the platform, so it must create the lead that protects the commission (invariant 2). In the first version this replaces chat for brokered properties.

## 1. Creating

- `POST /api/v1/properties/{id}/viewings`: `scheduled_at` (future, within 30 days, inside the hours of a setting, 9:00 to 21:00 Cairo by default), optional note. Signed in, confirmed phone, not the owner, not blocked.
    - **Brokered:** `counterpart_id` null; the platform's sales team handles it in the panel. **The `leads` row (channel `viewing`, source the booking) is created in the same transaction** (invariant 2), tested by failing the lead insert and checking no booking remains.
    - Otherwise the property's owner is the counterpart and answers in the app.
- `POST /api/v1/providers/{id}/bookings`: `scheduled_at`, address note and pin (exact, seen only by the two parties), note, optional `request_reply_id` when it comes from a reply (task 013), optional `estimated_price`. The provider is the counterpart.
- Limits (settings): open bookings per resident, per pair.

## 2. Following it

- `GET /api/v1/me/bookings` (as resident) and `GET /api/v1/me/bookings/incoming` (as owner or craftsman), cursor, filter by status; `GET /api/v1/bookings/{id}` for the two parties with its events and `allowed_actions` (from the machine, for the caller's role).
- One endpoint per move (`confirm`, `decline`, `cancel`, `on-the-way`, `start`, `complete`, `no-show`), each one Action that consults the machine, writes the event and dispatches an event after commit (notifications in task 017).
- **Rescheduling** (DECISIONS 60): `POST /bookings/{id}/reschedule` with a new time and reason, by either party while `requested` or `confirmed`; an event records old and new. When the resident moves a confirmed booking it returns to `requested` (the counterpart must accept again); when the counterpart moves it, it stays confirmed and the resident may cancel. Record as Review.
- **The system:** a scheduled idempotent job declines bookings left `requested` past a setting (24 hours, or 2 hours before the time); another marks confirmed viewings past their time by a day as needing an outcome in the panel (no automatic completion).
- A completed service visit adds one to the provider's `jobs_done` in the same transaction.
- The address and pin of a service visit are shown to the craftsman only once the booking is confirmed (privacy; record).

## 3. Admin

- **الحجوزات** under النشاط: all bookings with filters (kind, status, date, brokered); the timeline from `booking_events`.
- **Brokered viewings** (sales): a queue of requested ones; confirm (with the time agreed by phone, through reschedule if needed), decline, complete, no-show, acting as the platform (actor recorded). Sales sees the resident's number for a brokered viewing (they must call); logged.
- Leads: a read-only **العملاء المحتملين** list for sales and super admins (leads with channel, property, resident masked, date; corrections shown), the first piece of step 4.3.
- The dashboard's leads chart from `ADMIN_PANEL.md` (weekly, 8 weeks), now that leads come in.

## Acceptance

- `sail composer check` green.
- Real run: a viewing of a brokered property (lead created, sales confirms and completes in the panel or through the Actions), a viewing of a normal property (owner confirms), a service visit through confirm, on-the-way, start, complete (`jobs_done` +1), a reschedule each way, the auto-decline job with the clock moved.
- The brokered test that searches every booking response for the owner's number, id and name.
