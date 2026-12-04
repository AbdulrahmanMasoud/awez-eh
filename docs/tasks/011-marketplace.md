# Task 011: Second-hand marketplace

- **Branch:** `task/011-marketplace`, in `.worktrees/011-marketplace`.
- **Depends on:** task 010 (merged).
- **Build plan step:** 2.5. Expand it in `docs/BUILD_PLAN.md` first.

## Why

Used items are the simplest content: a resident sells a thing. With the shared pieces of tasks 008 to 010 this task should be mostly configuration; where it is not, improve the shared piece rather than copy.

## 1. Endpoints

- Owner: `POST /api/v1/used-items`, `PATCH`, the shared status endpoints (`sold` is the only terminal sale state; no `rented`), `GET /api/v1/me/used-items`. Photos through `AttachUploads` (10). Requires a confirmed phone. Stay public on edit: price, negotiable, photo removal or order; anything else goes back to review.
- Limits in `MarketplaceSettings` (admin page): 20 active items per account, 10 new a day.
- Public: `GET /api/v1/used-items` (published, cursor). Filters: `category` (several), `condition`, `price_min`/`price_max` (pounds, through `Money`), `negotiable`, `district_id`, `near`. Sort: `newest`, `price_asc`, `price_desc`, `nearest`. `EXPLAIN` per sort.
- `GET /api/v1/used-items/{id}` with a view count (task 008's rule), seller block (name, avatar, member since, confirmed phone), location rounded.
- `POST /api/v1/used-items/{id}/contact`: the shared reveal.
- `GET /api/v1/marketplace/options`: categories and conditions with labels and Lucide icons, districts.
- Ownership at the API level (invariant 1).

## 2. Admin panel

- **المستعمل** under المحتوى, the kind registered in المراجعة, the reject reasons extended with ones that fit (prohibited item, not second-hand, a service not an item).
- **Prohibited items:** a short list in `MarketplaceSettings` (weapons, medicines, animals, counterfeit goods) shown to residents in `options` and used as a reject reason. No automatic detection.

## 3. Demo

Demo used items get drawn photos.

## Acceptance

- `sail composer check` green.
- Real run: create, submit, approve, filters and sorts, contact, mark sold (gone from the list, visible in `me`).
- In the report: how much of this task was configuration of shared pieces versus new code (files and lines), as a check that tasks 008–010 left good patterns.
