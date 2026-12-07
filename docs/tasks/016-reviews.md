# Task 016: Reviews and badges

- **Branch:** `task/016-reviews`. **Depends on:** task 015. **Step:** 3.2 (expand it first).

## Why

Trust is what makes a resident call a stranger. Reviews come only after a finished booking, so they cannot be bought or faked from outside.

## 1. Reviews

- `POST /api/v1/bookings/{id}/review`: rating 1–5 and an optional comment, by the booking's resident, once, for a **completed service visit**, within 14 days of completion (a setting). Viewings are not reviewed in this version (record).
- The provider's `rating_sum` and `rating_count` change in the same transaction (task 009's ranking reads them).
- The craftsman answers once: `POST /api/v1/reviews/{id}/reply`.
- The resident may edit their review within 48 hours (the counters follow).
- `GET /api/v1/providers/{id}/reviews` (cursor, newest first; the reviewer's first name and initial only).
- A review can be reported (task 014). Moderators hide or restore it in the panel (`is_hidden`); a hidden review leaves the counters (and comes back on restore).

## 2. Badges

Computed, not stored by hand, each with its rule in a pure, unit-tested class and its thresholds in settings:

- **موثّق** (verified, task 009);
- **بيرد بسرعة**: median time to confirm or decline over the last 20 bookings under 30 minutes;
- **شغلانات كتير**: 20 completed jobs or more;
- **تقييم عالي**: average 4.5 or more over 10 reviews or more.

Shown in the provider's resources and filterable (`badge=`). A daily job refreshes the cached values.

## 3. Admin

- **التقييمات** under النشاط for moderators: list, filters (rating, hidden, reported), hide or restore with a reason.
- On a craftsman's page: rating, count, badges, their reviews.

## Acceptance

- `sail composer check` green; mutation testing of the badge rules.
- Real run: a completed demo visit reviewed, the ranking changed, the reply, an edit, hide and restore with the counters checked each time.
