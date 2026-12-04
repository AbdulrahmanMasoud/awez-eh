# Task 009: Craftsmen and services

- **Branch:** `task/009-services`, in `.worktrees/009-services`.
- **Depends on:** task 008 (merged as #16).
- **Build plan step:** 2.3. Expand it in `docs/BUILD_PLAN.md` into **Acceptance** and **Verify** lines from this brief first.

## Why

Craftsmen are what residents need most often. This is the second content domain with endpoints and moderation, so it is also where task 008's patterns become shared code.

## 0. Share what task 008 built, before copying it

Read task 008's code and pull out, into `App\Domains\Moderation` (or `App\Support` when it is not domain code), what this task and tasks 010 and 011 need too, so each is written once:

- registering a kind in المراجعة and the dashboard's محتاج قرارك (task 008 built it to be registered: use it);
- the owner's status endpoints (submit, pause, resume, archive) and `allowed_actions`;
- the contact reveal (phone + `wa.me`, rate limited) for non-brokered content;
- the "edited while published" rule as a small policy each domain configures (which fields keep it public);
- rounding a public location;
- the approval and rejection notifications.

Keep task 008's tests passing unchanged; they prove the refactor. Record what moved in `DECISIONS.md`.

## 1. The provider profile (one per user)

- `GET/POST/PATCH /api/v1/me/provider`: display name, bio, trades (one primary, up to 5), prices (`provider_prices`, edited as a whole ordered list), district, location (the pin of where they work from), service radius (1 to 30 km), years of experience, avatar and work photos (`AttachUploads`, task 007's limits). Requires a confirmed phone (DECISIONS 112).
- Moderated like properties: `draft` or `pending_review` on creation, the shared machine and status endpoints. **Stay public on edit:** prices, service radius, availability, removing or reordering photos. Anything else, or new photos, goes back to review.
- `is_available` stays off until step 4.2 (craftsman mode); not editable here.

## 2. Verification (the verified badge)

- `POST /api/v1/me/provider/verification`: the national ID's two sides as uploads, plus an optional photo of the craftsman holding it. They go to a **private** collection `verification_documents` (task 007's private disk), cleaned like photos.
- `providers.verification` goes `unverified → pending → verified | rejected` through Actions (`RequestVerification`, `ApproveVerification`, `RejectVerification` with a reason). A rejected provider may request again.
- **The ID images are deleted 30 days after the decision** by a scheduled, idempotent job; the decision, who made it and when stay in the activity log. Record this as a privacy decision.
- Verification is separate from moderation: an unverified profile can be published; the badge says which is which.

## 3. Public endpoints

- `GET /api/v1/providers`: published only, cursor pagination.
    - Filters: `trade_id` (several), `district_id`, `verified`, and `near` (`lat`, `lng`): **providers whose own service radius reaches the point** (`ST_DWithin(location, point, service_radius_m)`), not a radius chosen by the resident.
    - Sort: `rating` (default: a Bayesian average from `rating_sum` and `rating_count`, computed in SQL with an expression index; constants in config, so new craftsmen are not ranked first by one five-star review), `nearest`, `jobs_done`, `newest`.
    - `EXPLAIN` per sort in the report.
- `GET /api/v1/providers/{id}`: the profile, trades, price list (Money in pounds and piasters, never floats), work photos, rating and count, jobs done, verified badge, member since, location rounded.
- `POST /api/v1/providers/{id}/contact`: the shared contact reveal.
- `GET /api/v1/services/options`: trades with labels and icons, units, districts (cached).
- Reviews and bookings arrive in 3.1 and 3.2; their counters exist already.

## 4. Admin panel

- **الصنايعية** under المحتوى: list with status tabs and filters (trade, district, verified), the view page with photos, prices, owner (masked, "show number"), status history and the allowed actions.
- The kind **صنايعية** registered in المراجعة.
- A tab **طلبات التوثيق** for moderators: the ID images through 5-minute signed links (logged), approve, reject with a reason from a list (unclear photo, name mismatch, expired ID) or free text. The provider is notified.
- Permissions: moderators approve profiles and verification; data entry can view.

## 5. Demo

Demo providers get avatars and work photos (drawn, through the real conversion path), prices, a mix of verified and not.

## Acceptance

- `sail composer check` green, test counts in the report; task 008's tests unchanged and passing after the refactor.
- Ownership at the API level for every endpoint with an owner (invariant 1).
- Real run on the dev stack (fake sign-in): create a profile with photos, submit, approve, list with each filter and sort, request verification, approve it, see the badge, run the ID cleanup with the clock moved 30 days. Screenshots of the panel if you can drive a browser.
