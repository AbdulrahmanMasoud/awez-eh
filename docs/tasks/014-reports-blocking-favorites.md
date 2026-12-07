# Task 014: Reports, blocking and favorites

- **Branch:** `task/014-reports-blocking-favorites`. **Depends on:** task 013. **Step:** 2.9 (expand it first).
- Also carries the owner's answers of section 0 in `docs/tasks/RUN-014-021.md`.

## Why

Requests and replies go public without review, so reports are the brake. Blocking protects a resident from one person. Favorites let residents come back to a listing.

## 1. Reports

- `POST /api/v1/reports`: `type` (the morph names of properties, providers, places, used items, requests, request replies, reviews later, users), `id`, `reason` (the enum from task 003), optional `note`. Signed in with a confirmed phone. One open report per reporter and item (exists in the schema). Rate limit (a setting).
- **Automatic hiding** for content nobody reviewed before it went public (requests and replies): after 3 open reports from different accounts with confirmed phones (a setting), it is hidden at once and waits for a moderator. Reviewed content (properties, providers, places, used items) is never hidden automatically; its reports go to the queue with priority by count.
- `GET /api/v1/me/reports`: what I reported and its outcome (no details of the action against others).
- **Admin, البلاغات** (moderators): grouped by item, most reported first; the item, its reports, its owner (masked); actions: dismiss, or act through the item's own Actions (take down, close a request, hide a reply) and optionally suspend the owner (task 006's Action). Every decision resolves all open reports of the item, notifies reporters ("we looked at your report"), and is logged. A dashboard count.

## 2. Blocking

- `POST/DELETE /api/v1/blocks/{user_id}`, `GET /api/v1/me/blocks`. A table `user_blocks` (blocker, blocked, unique pair).
- Effects, each tested: the blocked user's requests, replies and listings disappear from the blocker's lists and feeds; the blocked user cannot reply to the blocker's requests, book with them (task 015) or reveal their number; matching (task 013) skips blocked pairs. Neither is told about the block.
- A user id is shown in the API only where blocking needs it (the advertiser block of a listing, a reply's author); never for a brokered property (invariant 2).

## 3. Favorites

- `PUT/DELETE /api/v1/favorites/{type}/{id}` (property, provider, place, used item), `GET /api/v1/me/favorites?type=` (cursor; unpublished items show as unavailable, not hidden, so the resident understands).
- `is_favorite` on list and detail resources for a signed-in caller, without an extra query per row.

## 4. From the last run

- `GET /api/v1/me/request-replies`: the requests I replied to, with my reply and the request's status (task 013's "not done").

## Acceptance

- `sail composer check` green; migrations verified on `testing`.
- Real run: three residents report a request and it is hidden; a moderator restores it; a block hides a resident's reply and stops their next reply; favorites listed with one unpublished.
