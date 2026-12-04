# Task 013: Requests ("what do you want")

- **Branch:** `task/013-requests`, in `.worktrees/013-requests`.
- **Depends on:** task 012 (merged).
- **Build plan step:** 2.7. Expand it in `docs/BUILD_PLAN.md` first.

## Why

When search finds nothing, a resident writes what they want and the right people answer. This is the app's name and its promise.

## 1. Writing a request

- `POST /api/v1/requests`: `area`, `trade_id` (services), `place_category_id` (places), `body`, optional budget (Money), district or a pin, up to 3 photos (`AttachUploads`). Expires after 7 days by default (`RequestsSettings`, admin page). Requires a confirmed phone.
- **Not reviewed before it shows** (DECISIONS: requests are not moderated; reports handle abuse). Limits: 3 open requests per account, 5 new a day (settings). A simple text filter refuses phone numbers and links in `body` (contact goes through replies), with a clear Arabic message.
- `GET /api/v1/me/requests`, `POST /api/v1/requests/{id}/close`, and `GET /api/v1/requests/{id}` for its owner with its replies.
- An hourly idempotent job expires old requests.

## 2. Who sees a request (matching)

`App\Domains\Requests\Actions\MatchRequest` decides, on creation, who is told:

- **services:** published providers with that trade whose service radius reaches the request's point (or district centre);
- **places:** owners of published places in that category (and its children) in that district or within 5 km;
- **real estate:** the platform's sales team, in the panel (these are commission opportunities), and owners of published, non-brokered properties in that district that match `purpose` if the body says it;
- **marketplace and other:** nobody is told; they appear in a public feed of open requests.

Matches are stored (`request_matches`: request, user, matched at, seen at), so the feed and the counts are queries, not recomputation. Matching runs in a queued, idempotent job (ids in, a unique key per request and user, invariant 7). Each match gets a database notification (push in 3.4).

- `GET /api/v1/requests/for-me`: open requests matched to me, newest first, marking them seen (`views_count` counts each matched user once).
- `GET /api/v1/requests/open`: the public feed (marketplace and other), signed in.

## 3. Replying

- `POST /api/v1/requests/{id}/replies`: from a matched user (or anyone signed in, for the public feed), `body` and an optional offered price; one reply per user per request, editable until the request closes. The same text filter.
- Replies are private (DECISIONS 46): the request's owner sees all; each replier sees only their own. The owner is notified of each reply. `replies_count` kept by the Action.
- A reply links to the replier's provider profile or place when they have one, so the resident can open it. Contact itself happens through the profile's contact or chat (2.8).
- Ownership at the API level for every endpoint (invariant 1), including that a non-matched user cannot read a services request's details.

## 4. Admin panel

- **الطلبات** under النشاط: all requests, filters (area, status, district, has replies), each with its matches and replies; close a request with a reason (abuse).
- **Real-estate requests** for sales: a view of open real-estate requests in their district, so sales can answer as the platform (a reply by the platform account).
- Dashboard: the **طلبات من غير رد** widget from `ADMIN_PANEL.md` (open requests older than an hour with no reply), with a button that runs the matching again with a wider radius (twice the default).

## 5. Demo

Demo requests across the areas with matches and replies.

## Acceptance

- `sail composer check` green; migrations (`request_matches`) verified on `testing`.
- Real run: a resident asks for a plumber with a pin; the right demo providers are matched (and one outside its radius is not); one replies; the resident sees the reply, the other providers do not see each other's; the request expires with the clock moved.
- A table in the report of who was matched for one request in each area, and why.
