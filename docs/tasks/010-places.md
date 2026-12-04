# Task 010: Restaurants, shops and pharmacies

- **Branch:** `task/010-places`, in `.worktrees/010-places`.
- **Depends on:** task 009 (merged).
- **Build plan step:** 2.4. Expand it in `docs/BUILD_PLAN.md` first.

## Why

Places are what residents open the app for every day: what is open now, near, and what it sells. Most places will be entered by the team (data entry), and their owners claim them later.

Use the shared pieces from task 009 (review registration, status endpoints, contact, edit rule, notifications).

## 1. "Open now" in the database

- A scope `openNow(CarbonImmutable $moment)` on `Place`, computed **in SQL** from `opening_hours` with Cairo wall-clock time (DECISIONS 40): today's rows where `opens_at <= now < closes_at`, rows crossing midnight (`closes_at <= opens_at`) from today and from yesterday, split shifts, 24-hour days. Pagination needs it in SQL, not in PHP.
- **It must agree with `OpeningHoursCalculator`** (task 003): a test builds many places with random hours (across midnight, split, closed days, 24 hours) and checks the scope and the calculator give the same answer at many random moments, including the exact opening and closing minutes and both sides of a daylight-saving change.
- Each place's next change for the app: `open_until` ("يقفل 11:00 م") or `opens_at_next` ("يفتح بكرة 9:00 ص"), from the calculator.

## 2. Public endpoints

- `GET /api/v1/places`: published only, cursor pagination. Filters: `category_id` (a parent includes its children), `district_id`, `near` (lat, lng, radius up to 20 km), `open_now`, `delivers`, `has_offers` (an offer active now). Sort: `nearest`, `newest`, `name`. `EXPLAIN` per sort.
- `GET /api/v1/places/{id}`: details, logo, cover, photos, phone and WhatsApp **shown directly** (a place's number is a business's public number, not a person's; record this), hours for the week, open now and next change, items (menu or products, grouped as the owner orders them), offers active now.
- `GET /api/v1/places/options`: categories as a tree with icons, districts (cached).
- A place's location is a business address: shown exactly, not rounded (record).

## 3. Owners

- `POST /api/v1/places`: an advertiser adds their place (pending review), with logo, cover, photos, hours, phone, WhatsApp. Requires a confirmed phone.
- **Claiming:** `POST /api/v1/places/{id}/claim` for a place with no owner: a note and proof (a photo of the shop sign with the owner, or a commercial register: uploads to a private collection). A new table `place_claims` (user, place, note, `status` pending/approved/rejected, decided by, reason; one open claim per place and user). Approving sets `places.user_id` through a Places Action and notifies; the proof images are deleted 30 days after the decision (the job from task 009, generalized).
- `PATCH /api/v1/places/{id}`, the shared status endpoints, `GET /api/v1/me/places`. Stay public on edit: hours, phone, WhatsApp, delivers, items, offers, photo removal or order. Name, category, description, location or new photos go back to review.
- **Items:** `GET/POST/PATCH/DELETE /api/v1/places/{id}/items`, with a photo each, price optional (Money), available or not, reorder. Not reviewed (reports handle abuse; step 2.9).
- **Offers:** the same for `place_offers` (title, description, start, end, optional photo). Not reviewed. At most 5 active offers per place (a setting).
- **Hours:** `PUT /api/v1/places/{id}/hours` replaces the week (validated: no overlapping shifts on a day).
- Ownership at the API level for every endpoint (invariant 1), items and offers included.

## 4. Admin panel

- **الأماكن** under المحتوى, for data entry (create and edit), moderators (approve) and super admins: list with status tabs, filters (category, district, has owner, open now); relation managers for items, offers and hours (a week editor); the media fields from task 007.
- **Places entered by data entry still start pending review** (invariant 9). So the review queue gets **bulk approve** (select rows, approve, one activity entry per place), for the first 100 places of phase 0.
- **طلبات الملكية** (claims) for moderators: proof through signed links, approve or reject with a reason, notifications.
- The kind **أماكن** registered in المراجعة.

## 5. Demo

Demo places get logos, covers and photos (drawn), realistic hours (pharmacies 24 hours and late, restaurants past midnight, shops with a midday break), items and a few active offers.

## Acceptance

- `sail composer check` green; the scope-versus-calculator test's size (places, moments) in the report.
- Migrations (`place_claims`) verified on `testing`.
- Real run: data entry adds a place in the panel (or through its Action), bulk approve, `open_now` at three moments (morning, past midnight, during a break), an owner claims an unowned place and gets it, edits hours and adds an offer, the place answers with "يقفل" and "يفتح".
